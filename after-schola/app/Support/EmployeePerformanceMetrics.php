<?php

namespace App\Support;

use App\Models\EmployeeProfile;
use App\Models\ProgressReport;
use App\Models\StaffAttendance;
use App\Models\StudentAttendance;
use App\Models\TrainerAttendance;

/** Aggregates real operational metrics for an employee over a review period. */
class EmployeePerformanceMetrics
{
    /** @return array<string, int|float|null> */
    public static function collect(EmployeeProfile $employee, string $periodStart, string $periodEnd): array
    {
        $trainerAtt = TrainerAttendance::where('trainer_id', $employee->user_id)
            ->whereHas('classSession', fn ($q) => $q->whereDate('date', '>=', $periodStart)->whereDate('date', '<=', $periodEnd))
            ->get(['status']);
        $trainerTotal = $trainerAtt->count();
        $trainerSessions = $trainerAtt->whereIn('status', ['hadir', 'terlambat'])->count();
        $trainerOnTime = $trainerAtt->where('status', 'hadir')->count();
        $trainerPunctuality = $trainerTotal > 0 ? round(($trainerOnTime / $trainerTotal) * 100, 2) : null;

        $studentAtt = StudentAttendance::whereHas('classSession', fn ($q) => $q
            ->where('trainer_id', $employee->user_id)
            ->whereDate('date', '>=', $periodStart)
            ->whereDate('date', '<=', $periodEnd))
            ->get(['is_present']);
        $studentTotal = $studentAtt->count();
        $studentPresent = $studentAtt->where('is_present', true)->count();
        $studentRate = $studentTotal > 0 ? round(($studentPresent / $studentTotal) * 100, 2) : null;

        $reportsPublished = ProgressReport::where('status', 'terkirim')
            ->whereHas('evaluation', fn ($q) => $q->where('evaluator_id', $employee->user_id))
            ->whereDate('sent_at', '>=', $periodStart)
            ->whereDate('sent_at', '<=', $periodEnd)
            ->count();

        $staffAtt = StaffAttendance::where('employee_profile_id', $employee->id)
            ->whereDate('date', '>=', $periodStart)
            ->whereDate('date', '<=', $periodEnd)
            ->get(['status']);
        $staffPresent = $staffAtt->whereIn('status', ['hadir', 'terlambat'])->count();
        $staffOnTime = $staffAtt->where('status', 'hadir')->count();
        $staffPunctuality = $staffPresent > 0 ? round(($staffOnTime / $staffPresent) * 100, 2) : null;

        return [
            'metric_trainer_sessions' => $trainerSessions,
            'metric_trainer_punctuality_pct' => $trainerPunctuality,
            'metric_student_attendance_pct' => $studentRate,
            'metric_reports_published' => $reportsPublished,
            'metric_staff_attendance_days' => $staffPresent,
            'metric_staff_punctuality_pct' => $staffPunctuality,
        ];
    }
}
