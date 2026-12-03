<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\MakeupClassCredit;
use App\Models\Student;
use App\Models\StudentAbsenceNotice;
use App\Support\OperationalPolicy;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Parent child absence notice submission with Timedoor Academy Make-Up Credit rules:
 * - MF-36: Rejects past/started or locked sessions; deduplicates per (session, student).
 * - D-04: Caps automatic Make-Up Credits per cycle (OperationalPolicy::maxMakeupCreditsPerCycle, default 2).
 * - MF-37: Auto-expires overdue credits before evaluating quota.
 */
class StudentAbsenceNoticeController extends Controller
{
    public function storeByParent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'class_session_id' => ['required', 'integer', Rule::exists('class_sessions', 'id')],
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'reason_type' => ['required', Rule::in(StudentAbsenceNotice::REASON_TYPES)],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $student = Student::where('parent_id', $request->user()->id)->findOrFail($data['student_id']);
        $session = ClassSession::whereNotNull('class_group_id')->with('classGroup')->findOrFail($data['class_session_id']);

        $enrollment = Enrollment::where('student_id', $student->id)
            ->where('class_group_id', $session->class_group_id)
            ->where('status', 'aktif')
            ->first();
        if (! $enrollment) {
            abort(404);
        }
        if ($session->is_locked) {
            throw ValidationException::withMessages(['class_session_id' => ['Sesi sudah dikunci sehingga izin tidak dapat dikirim.']]);
        }

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $now = now($tz);
        $sessionStart = Carbon::parse($session->date->toDateString().' '.substr((string) ($session->start_time ?: '09:00'), 0, 5), $tz);

        // MF-36: Prevent submitting an absence notice after the session has already started/passed.
        if ($now->gt($sessionStart)) {
            throw ValidationException::withMessages([
                'class_session_id' => ['Izin tidak dapat diajukan karena jadwal sesi ini sudah dimulai atau berlalu.'],
            ]);
        }

        // MF-37: Auto-expire any overdue available credits for this student.
        MakeupClassCredit::where('student_id', $student->id)
            ->where('status', 'available')
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<', $now->toDateString())
            ->update(['status' => 'expired']);

        $notice = StudentAbsenceNotice::updateOrCreate(
            ['class_session_id' => $session->id, 'student_id' => $student->id],
            [
                'parent_id' => $request->user()->id,
                'reason_type' => $data['reason_type'],
                'reason' => $data['reason'],
                'status' => 'submitted',
            ]
        );

        $noticeHours = OperationalPolicy::makeupCreditNoticeHours();
        $expiryDays = OperationalPolicy::makeupCreditExpiryDays();
        $maxPerCycle = OperationalPolicy::maxMakeupCreditsPerCycle();
        $makeupCredit = MakeupClassCredit::where('absence_notice_id', $notice->id)->first();
        $makeupCapped = false;

        if (! $makeupCredit && $now->lte($sessionStart->copy()->subHours($noticeHours))) {
            $cycleStart = $enrollment->start_date
                ? Carbon::parse($enrollment->start_date, $tz)->startOfDay()
                : $now->copy()->subDays(90);

            $cycleCount = MakeupClassCredit::where('student_id', $student->id)
                ->where('created_at', '>=', $cycleStart)
                ->whereIn('status', ['available', 'scheduled', 'used'])
                ->count();

            if ($maxPerCycle > 0 && $cycleCount >= $maxPerCycle) {
                $makeupCapped = true;
            } else {
                $makeupCredit = MakeupClassCredit::create([
                    'absence_notice_id' => $notice->id,
                    'student_id' => $student->id,
                    'branch_id' => $session->classGroup->branch_id,
                    'source_session_id' => $session->id,
                    'status' => 'available',
                    'expires_at' => $now->copy()->addDays($expiryDays)->toDateString(),
                    'notes' => 'Kredit pengganti otomatis (izin '.$data['reason_type'].' H-'.$noticeHours.' jam)',
                ]);
            }
        }

        return response()->json([
            'data' => $notice,
            'makeup_credit_granted' => (bool) $makeupCredit,
            'makeup_credit_id' => $makeupCredit?->id,
            'makeup_credit_capped' => $makeupCapped,
            'max_makeup_credits_per_cycle' => $maxPerCycle,
        ], 201);
    }

    /** Parent cancels an absence notice before the session starts and releases any unused Make-Up Credit. */
    public function cancelByParent(Request $request, StudentAbsenceNotice $notice): JsonResponse
    {
        if ((int) $notice->parent_id !== (int) $request->user()->id) {
            abort(404);
        }

        $session = $notice->classSession;
        if ($session) {
            $tz = config('app.display_timezone', 'Asia/Jakarta');
            $sessionStart = Carbon::parse($session->date->toDateString().' '.substr((string) ($session->start_time ?: '09:00'), 0, 5), $tz);
            if ($session->is_locked || now($tz)->gt($sessionStart)) {
                throw ValidationException::withMessages(['notice' => ['Izin tidak dapat dibatalkan karena sesi sudah dimulai atau dikunci.']]);
            }
        }

        $credit = MakeupClassCredit::where('absence_notice_id', $notice->id)->first();
        if ($credit) {
            if ($credit->status !== 'available') {
                throw ValidationException::withMessages(['notice' => ['Izin tidak dapat dibatalkan karena kredit Make-Up terkait sudah dijadwalkan/digunakan.']]);
            }
            $credit->delete();
        }

        $notice->delete();

        return response()->json(['message' => 'Pemberitahuan izin berhasil dibatalkan.']);
    }

    public function indexForSession(Request $request, ClassSession $classSession): JsonResponse
    {
        $this->authorize('viewRegular', $classSession);

        $notices = $classSession->absenceNotices()->with(['student:id,name', 'parent:id,name'])->get()->map(fn (StudentAbsenceNotice $n) => [
            'id' => $n->id,
            'student_id' => $n->student_id,
            'student_name' => $n->student?->name,
            'parent_name' => $n->parent?->name,
            'reason_type' => $n->reason_type,
            'reason' => $n->reason,
            'status' => $n->status,
        ]);

        return response()->json(['data' => $notices]);
    }
}
