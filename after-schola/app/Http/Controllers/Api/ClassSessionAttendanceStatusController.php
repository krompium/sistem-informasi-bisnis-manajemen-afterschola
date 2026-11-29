<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\StudentAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** 4-state regular student attendance (hadir / izin / sakit / alpha) while keeping is_present synced. */
class ClassSessionAttendanceStatusController extends Controller
{
    public function index(ClassSession $classSession): JsonResponse
    {
        $this->authorize('viewRegular', $classSession);

        $statuses = $classSession->studentAttendances()
            ->get(['student_id', 'is_present', 'attendance_status', 'note'])
            ->mapWithKeys(fn (StudentAttendance $a) => [$a->student_id => [
                'attendance_status' => $a->attendance_status ?: ($a->is_present ? 'hadir' : 'alpha'),
                'is_present' => (bool) $a->is_present,
                'note' => $a->note,
            ]]);

        return response()->json(['data' => $statuses]);
    }

    public function sync(Request $request, ClassSession $classSession): JsonResponse
    {
        $this->authorize('viewRegular', $classSession);
        if ($classSession->is_locked) {
            throw ValidationException::withMessages(['session' => ['Sesi sudah dikunci dan absensi tidak dapat diubah.']]);
        }

        $data = $request->validate([
            'attendances' => ['required', 'array', 'min:1'],
            'attendances.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'attendances.*.attendance_status' => ['required', Rule::in(StudentAttendance::STATUSES)],
            'attendances.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $enrolledIds = Enrollment::where('class_group_id', $classSession->class_group_id)
            ->whereDate('start_date', '<=', $classSession->date)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $classSession->date))
            ->pluck('student_id')
            ->all();

        foreach ($data['attendances'] as $row) {
            if (! in_array((int) $row['student_id'], $enrolledIds, true)) {
                throw ValidationException::withMessages(['attendances' => ['Siswa #'.$row['student_id'].' tidak terdaftar aktif pada sesi ini.']]);
            }
            StudentAttendance::updateOrCreate(
                ['class_session_id' => $classSession->id, 'student_id' => $row['student_id']],
                [
                    'attendance_status' => $row['attendance_status'],
                    'is_present' => $row['attendance_status'] === 'hadir',
                    'note' => $row['note'] ?? null,
                ]
            );
        }

        return $this->index($classSession);
    }
}
