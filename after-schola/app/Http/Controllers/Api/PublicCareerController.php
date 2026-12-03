<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\JobApplicationResource;
use App\Http\Resources\JobPostingResource;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Support\TurnstileVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Public career board (/karir) and applicant submission endpoint (no auth, throttled). */
class PublicCareerController extends Controller
{
    public function index(Request $request)
    {
        $query = JobPosting::publiclyOpen()
            ->with(['branch:id,code,name,address', 'department:id,name', 'jobPosition:id,title,level'])
            ->orderByDesc('published_at')
            ->latest('id');

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->filled('employment_type')) {
            $query->where('employment_type', $request->query('employment_type'));
        }
        if ($request->filled('work_mode')) {
            $query->where('work_mode', $request->query('work_mode'));
        }
        if ($q = trim((string) $request->query('search', ''))) {
            $query->where('title', 'like', '%'.$q.'%');
        }

        return JobPostingResource::collection($query->get());
    }

    public function show(string $slug)
    {
        $job = JobPosting::publiclyOpen()
            ->where('slug', $slug)
            ->with(['branch:id,code,name,address', 'department:id,name', 'jobPosition:id,title,level'])
            ->firstOrFail();

        return new JobPostingResource($job);
    }

    public function apply(Request $request, string $slug, TurnstileVerifier $turnstile)
    {
        $turnstile->verify($request);
        $job = JobPosting::publiclyOpen()->where('slug', $slug)->firstOrFail();

        $data = $request->validate([
            'applicant_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'education' => ['nullable', 'string', 'max:120'],
            'experience_years' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'portfolio_url' => ['nullable', 'url', 'max:500'],
            'cover_letter' => ['nullable', 'string', 'max:3000'],
            'resume' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
        ]);

        $email = Str::lower(trim($data['email']));
        if (JobApplication::where('job_posting_id', $job->id)->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => ['Email ini sudah melamar pada lowongan yang sama.']]);
        }

        $file = $request->file('resume');
        $path = $file->storeAs('hr-resumes', Str::uuid().'.'.$file->extension(), 'local');

        $application = JobApplication::create([
            'job_posting_id' => $job->id,
            'branch_id' => $job->branch_id,
            'applicant_name' => $data['applicant_name'],
            'email' => $email,
            'phone' => $data['phone'],
            'education' => $data['education'] ?? null,
            'experience_years' => $data['experience_years'] ?? 0,
            'portfolio_url' => $data['portfolio_url'] ?? null,
            'cover_letter' => $data['cover_letter'] ?? null,
            'resume_path' => $path,
            'stage' => 'applied',
        ]);

        return (new JobApplicationResource($application->load(['jobPosting:id,slug,title,employment_type', 'branch:id,name'])))
            ->response()->setStatusCode(201);
    }
}
