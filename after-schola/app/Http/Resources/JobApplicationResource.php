<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_posting_id' => $this->job_posting_id,
            'branch_id' => $this->branch_id,
            'job' => $this->whenLoaded('jobPosting', fn () => [
                'id' => $this->jobPosting->id,
                'slug' => $this->jobPosting->slug,
                'title' => $this->jobPosting->title,
                'employment_type' => $this->jobPosting->employment_type,
            ]),
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch->id, 'name' => $this->branch->name]),
            'applicant_name' => $this->applicant_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'education' => $this->education,
            'experience_years' => (int) $this->experience_years,
            'portfolio_url' => $this->portfolio_url,
            'cover_letter' => $this->cover_letter,
            'has_resume' => (bool) $this->resume_path,
            'stage' => $this->stage,
            'rating' => $this->rating,
            'interview_at' => $this->interview_at?->toISOString(),
            'notes' => $this->notes,
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->name),
            'hired_user_id' => $this->hired_user_id,
            'hired_employee_profile_id' => $this->hired_employee_profile_id,
            'hired_at' => $this->hired_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
