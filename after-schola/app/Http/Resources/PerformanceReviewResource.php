<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PerformanceReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_profile_id' => $this->employee_profile_id,
            'branch_id' => $this->branch_id,
            'period_label' => $this->period_label,
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'status' => $this->status,
            'final_score' => (float) $this->final_score,
            'rating' => $this->rating,
            'metrics' => [
                'trainer_sessions' => (int) $this->metric_trainer_sessions,
                'trainer_punctuality_pct' => $this->metric_trainer_punctuality_pct,
                'student_attendance_pct' => $this->metric_student_attendance_pct,
                'reports_published' => (int) $this->metric_reports_published,
                'staff_attendance_days' => (int) $this->metric_staff_attendance_days,
                'staff_punctuality_pct' => $this->metric_staff_punctuality_pct,
            ],
            'strengths' => $this->strengths,
            'improvements' => $this->improvements,
            'goals' => $this->goals,
            'finalized_at' => $this->finalized_at?->toISOString(),
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'name' => $this->branch->name]),
            'employee' => $this->whenLoaded('employeeProfile', fn () => [
                'id' => $this->employeeProfile->id,
                'employee_code' => $this->employeeProfile->employee_code,
                'name' => $this->employeeProfile->relationLoaded('user') ? $this->employeeProfile->user?->name : null,
                'department' => $this->employeeProfile->relationLoaded('department') ? $this->employeeProfile->department?->name : null,
                'position' => $this->employeeProfile->relationLoaded('jobPosition') ? $this->employeeProfile->jobPosition?->title : null,
            ]),
            'scores' => $this->whenLoaded('scores', fn () => $this->scores->map(fn ($s) => [
                'id' => $s->id,
                'kpi_template_id' => $s->kpi_template_id,
                'kpi_name' => $s->kpi_name,
                'weight_percent' => (int) $s->weight_percent,
                'max_score' => (int) $s->max_score,
                'score' => (float) $s->score,
                'weighted_score' => (float) $s->weighted_score,
                'note' => $s->note,
            ])->values()->all()),
        ];
    }
}
