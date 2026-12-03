<?php

namespace App\Support;

use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Registration;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Places a verified & paid registration into a class group.
 * Patch 20: Allows 1 student to enroll in MULTIPLE distinct programs simultaneously while checking session time clashes
 * and snapshotting sessions_quota from the program.
 */
class StudentPlacement
{
    public function place(Registration $registration, ClassGroup $classGroup, ?string $overrideReason): Enrollment
    {
        return DB::transaction(function () use ($registration, $classGroup, $overrideReason) {
            $classGroup = ClassGroup::lockForUpdate()->with('program')->findOrFail($classGroup->id);

            if ($registration->status !== 'terverifikasi') {
                $this->reject('registration', 'Pendaftaran belum terverifikasi.');
            }
            if (! $registration->invoices()->where('status', 'paid')->exists()) {
                $this->reject('registration', 'Pembayaran pendaftaran belum lunas.');
            }

            if (! $classGroup->is_active) {
                $this->reject('class_group_id', 'Kelas sudah diarsipkan.');
            }
            if ($classGroup->program_id !== $registration->program_id) {
                $this->reject('class_group_id', 'Program kelas berbeda dari program pendaftaran.');
            }
            if ($classGroup->branch_id !== $registration->branch_id) {
                $this->reject('class_group_id', 'Cabang kelas berbeda dari cabang pendaftaran.');
            }

            $student = $registration->student;
            if (! $student && $registration->lead?->parent_id) {
                // Reuse existing child profile under the same parent if taking a second different program.
                $normName = mb_strtolower(trim((string) $registration->student_name));
                $candidate = Student::where('parent_id', $registration->lead->parent_id)
                    ->where('branch_id', $registration->branch_id)
                    ->whereRaw('LOWER(TRIM(name)) = ?', [$normName])
                    ->first();
                if ($candidate && ! $candidate->enrollments()->where('status', 'aktif')->whereHas('classGroup', fn ($g) => $g->where('program_id', $classGroup->program_id))->exists()) {
                    $student = $candidate;
                }
            }

            // Multi-program rule: block duplicate active enrollment in the SAME program, allow DIFFERENT programs.
            if ($student) {
                $sameProgramActive = $student->enrollments()
                    ->where('status', 'aktif')
                    ->whereHas('classGroup', fn ($g) => $g->where('program_id', $classGroup->program_id))
                    ->exists();
                if ($sameProgramActive) {
                    $this->reject('registration', 'Siswa ini sudah aktif pada kelas di program yang sama.');
                }

                $this->assertNoStudentScheduleClash($student, $classGroup);
            }

            $eval = $registration->decision?->evaluation;
            // MF-14: Ignore trial recommended_level_id if parent switched to a different program.
            $recommendedLevelId = ($eval && (int) $eval->program_id === (int) $registration->program_id)
                ? $eval->recommended_level_id
                : null;
            $overriding = $recommendedLevelId !== null && $recommendedLevelId !== $classGroup->level_id;
            if ($overriding && blank($overrideReason)) {
                $this->reject('level_override_reason', 'Level kelas berbeda dari rekomendasi trial; alasan wajib diisi.');
            }

            if ($classGroup->activeEnrollments()->count() >= $classGroup->capacity) {
                $this->reject('class_group_id', 'Kelas sudah penuh.');
            }

            $student ??= Student::create([
                'name' => $registration->student_name,
                'branch_id' => $registration->branch_id,
                'parent_id' => $registration->lead?->parent_id,
            ]);
            $student->ensureStudentCode();

            if ($registration->student_id !== $student->id) {
                $registration->update(['student_id' => $student->id]);
            }

            return Enrollment::create([
                'class_group_id' => $classGroup->id,
                'student_id' => $student->id,
                'start_date' => now(config('app.display_timezone'))->toDateString(),
                'status' => 'aktif',
                'sessions_quota' => $classGroup->program?->sessions_quota,
                'sessions_used' => 0,
                'level_override_reason' => $overriding ? $overrideReason : null,
            ]);
        });
    }

    /** Transfer an active student enrollment to another class/level while carrying remaining session quota. */
    public function transfer(Enrollment $enrollment, ClassGroup $targetClassGroup, string $reason): Enrollment
    {
        return DB::transaction(function () use ($enrollment, $targetClassGroup, $reason) {
            $lockedEnrollment = Enrollment::lockForUpdate()->with('classGroup')->findOrFail($enrollment->id);
            $target = ClassGroup::lockForUpdate()->with('program')->findOrFail($targetClassGroup->id);

            if ($lockedEnrollment->status !== 'aktif') {
                $this->reject('enrollment', 'Hanya keanggotaan aktif yang dapat dipindahkan.');
            }
            if ($target->id === $lockedEnrollment->class_group_id) {
                $this->reject('target_class_group_id', 'Kelas tujuan harus berbeda dari kelas saat ini.');
            }
            if (! $target->is_active) {
                $this->reject('target_class_group_id', 'Kelas tujuan sudah diarsipkan.');
            }
            if ($target->branch_id !== $lockedEnrollment->classGroup->branch_id) {
                $this->reject('target_class_group_id', 'Kelas tujuan harus berada di cabang yang sama.');
            }
            if ($target->program_id !== $lockedEnrollment->classGroup->program_id) {
                $this->reject('target_class_group_id', 'Kelas tujuan harus berada dalam program yang sama.');
            }
            if ($target->activeEnrollments()->count() >= $target->capacity) {
                $this->reject('target_class_group_id', 'Kelas tujuan sudah penuh.');
            }

            $today = now(config('app.display_timezone'))->toDateString();
            $lockedEnrollment->update([
                'status' => 'pindah',
                'end_date' => $today,
            ]);

            $remainingQuota = $lockedEnrollment->sessions_quota !== null
                ? max(1, (int) $lockedEnrollment->sessions_quota - (int) $lockedEnrollment->sessions_used)
                : $target->program?->sessions_quota;

            return Enrollment::create([
                'class_group_id' => $target->id,
                'student_id' => $lockedEnrollment->student_id,
                'start_date' => $today,
                'status' => 'aktif',
                'sessions_quota' => $remainingQuota,
                'sessions_used' => 0,
                'level_override_reason' => $reason,
            ]);
        });
    }

    /** Ensure upcoming sessions of target class do not overlap with other active classes of this student. */
    private function assertNoStudentScheduleClash(Student $student, ClassGroup $targetClass): void
    {
        $otherGroupIds = $student->enrollments()->where('status', 'aktif')->pluck('class_group_id')->all();
        if ($otherGroupIds === []) {
            return;
        }

        $today = now(config('app.display_timezone'))->toDateString();
        $targetSessions = ClassSession::where('class_group_id', $targetClass->id)
            ->whereDate('date', '>=', $today)
            ->get(['date', 'start_time', 'end_time']);
        if ($targetSessions->isEmpty()) {
            return;
        }

        $otherSessions = ClassSession::whereIn('class_group_id', $otherGroupIds)
            ->whereDate('date', '>=', $today)
            ->get(['date', 'start_time', 'end_time'])
            ->groupBy(fn (ClassSession $s) => $s->date->toDateString());

        foreach ($targetSessions as $ts) {
            $day = $ts->date->toDateString();
            foreach ($otherSessions->get($day, collect()) as $os) {
                if (substr((string) $os->start_time, 0, 5) < substr((string) $ts->end_time, 0, 5)
                    && substr((string) $os->end_time, 0, 5) > substr((string) $ts->start_time, 0, 5)) {
                    $this->reject('class_group_id', "Jadwal kelas bertabrakan dengan kelas aktif lain milik siswa pada {$day}.");
                }
            }
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
