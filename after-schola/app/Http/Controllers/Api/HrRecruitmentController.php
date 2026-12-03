<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\JobApplicationResource;
use App\Http\Resources\JobPostingResource;
use App\Models\Branch;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\SalaryStructure;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use App\Support\CodeGenerator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** HR Slice 4: ATS job postings, candidate pipeline, private CV download, and 1-click hire onboarding. */
class HrRecruitmentController extends Controller
{
    public function jobs(Request $request)
    {
        $query = JobPosting::visibleTo($request->user())
            ->with(['branch:id,code,name,address', 'department:id,name', 'jobPosition:id,title,level'])
            ->withCount('applications')
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        return JobPostingResource::collection($query->get());
    }

    public function storeJob(Request $request)
    {
        $actor = $request->user();
        $rawBranch = $request->input('branch_id');
        if (is_numeric($rawBranch) && Branch::whereKey((int) $rawBranch)->exists() && ! $actor->handlesBranch((int) $rawBranch)) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'job_position_id' => ['nullable', 'integer', Rule::exists('job_positions', 'id')],
            'title' => ['required', 'string', 'max:160'],
            'employment_type' => ['required', Rule::in(EmployeeProfile::TYPES)],
            'work_mode' => ['required', Rule::in(JobPosting::WORK_MODES)],
            'salary_min' => ['nullable', 'numeric', 'min:0'],
            'salary_max' => ['nullable', 'numeric', 'gte:salary_min'],
            'quota' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'description' => ['required', 'string', 'max:5000'],
            'requirements' => ['required', 'string', 'max:5000'],
            'benefits' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(JobPosting::STATUSES)],
            'closes_at' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $baseSlug = Str::slug($data['title']);
        $slug = $baseSlug.'-'.Str::lower(Str::random(5));

        $job = JobPosting::create([
            ...$data,
            'slug' => $slug,
            'published_at' => $data['status'] === 'published' ? now() : null,
            'created_by' => $actor->id,
        ]);

        return (new JobPostingResource($job->load(['branch:id,code,name,address', 'department:id,name', 'jobPosition:id,title,level'])->loadCount('applications')))
            ->response()->setStatusCode(201);
    }

    public function updateJob(Request $request, JobPosting $jobPosting)
    {
        $actor = $request->user();
        if (! $actor->handlesBranch($jobPosting->branch_id)) {
            abort(404);
        }
        if ($request->filled('branch_id') && ! $actor->handlesBranch($request->integer('branch_id'))) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['sometimes', 'required', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'job_position_id' => ['nullable', 'integer', Rule::exists('job_positions', 'id')],
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'employment_type' => ['sometimes', 'required', Rule::in(EmployeeProfile::TYPES)],
            'work_mode' => ['sometimes', 'required', Rule::in(JobPosting::WORK_MODES)],
            'salary_min' => ['nullable', 'numeric', 'min:0'],
            'salary_max' => ['nullable', 'numeric', 'min:0'],
            'quota' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'description' => ['sometimes', 'required', 'string', 'max:5000'],
            'requirements' => ['sometimes', 'required', 'string', 'max:5000'],
            'benefits' => ['nullable', 'string', 'max:3000'],
            'status' => ['sometimes', 'required', Rule::in(JobPosting::STATUSES)],
            'closes_at' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (($data['status'] ?? null) === 'published' && ! $jobPosting->published_at) {
            $data['published_at'] = now();
        }

        $jobPosting->update($data);

        return new JobPostingResource($jobPosting->fresh()->load(['branch:id,code,name,address', 'department:id,name', 'jobPosition:id,title,level'])->loadCount('applications'));
    }

    public function applications(Request $request)
    {
        $query = JobApplication::visibleTo($request->user())
            ->with(['jobPosting:id,slug,title,employment_type', 'branch:id,name', 'reviewer:id,name'])
            ->latest('id');

        if ($request->filled('job_posting_id')) {
            $query->where('job_posting_id', $request->integer('job_posting_id'));
        }
        if ($request->filled('stage')) {
            $query->where('stage', $request->query('stage'));
        }
        if ($q = trim((string) $request->query('search', ''))) {
            $like = '%'.$q.'%';
            $query->where(fn ($sub) => $sub->where('applicant_name', 'like', $like)->orWhere('email', 'like', $like));
        }

        return JobApplicationResource::collection($query->paginate(min($request->integer('per_page', 30), 100)));
    }

    public function updateStage(Request $request, JobApplication $application)
    {
        if (! $request->user()->handlesBranch($application->branch_id)) {
            abort(404);
        }
        if ($application->stage === 'hired') {
            throw ValidationException::withMessages(['stage' => ['Kandidat ini sudah diterima (hired).']]);
        }

        $data = $request->validate([
            'stage' => ['required', Rule::in(array_diff(JobApplication::STAGES, ['hired']))],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'interview_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $application->update([
            ...$data,
            'reviewed_by' => $request->user()->id,
        ]);

        return new JobApplicationResource($application->fresh()->load(['jobPosting:id,slug,title,employment_type', 'branch:id,name', 'reviewer:id,name']));
    }

    public function downloadResume(Request $request, JobApplication $application)
    {
        if (! $request->user()->handlesBranch($application->branch_id)) {
            abort(404);
        }
        if (! $application->resume_path || ! Storage::disk('local')->exists($application->resume_path)) {
            abort(404);
        }

        $ext = pathinfo($application->resume_path, PATHINFO_EXTENSION) ?: 'pdf';
        return Storage::disk('local')->download($application->resume_path, 'cv-'.Str::slug($application->applicant_name).'.'.$ext);
    }

    /** 1-Click Hire: converts an applicant into User + Role + EmployeeProfile (+ optional Contract/Salary) & emails password link. */
    public function hire(Request $request, JobApplication $application): JsonResponse
    {
        $actor = $request->user();
        if (! $actor->handlesBranch($application->branch_id)) {
            abort(404);
        }
        if (in_array($application->stage, ['hired', 'rejected'], true)) {
            throw ValidationException::withMessages(['stage' => ['Kandidat ini tidak dapat diproses hire (sudah hired/rejected).']]);
        }
        $normEmail = Str::lower(trim((string) $application->email));
        $existingUser = User::whereRaw('LOWER(email) = ?', [$normEmail])->first();
        $existingParentUser = null;
        if ($existingUser) {
            // MF-56: Allow hiring an existing Parent safely (keep parent role!), still reject existing staff accounts.
            if ($existingUser->hasAnyRole(['management', 'hr', 'finance', 'trainer', 'developer']) || EmployeeProfile::where('user_id', $existingUser->id)->exists()) {
                throw ValidationException::withMessages(['email' => ['Email pelamar sudah terdaftar sebagai akun staf/karyawan di sistem.']]);
            }
            $existingParentUser = $existingUser;
        }

        $posting = $application->jobPosting;
        $needsEnd = in_array($posting->employment_type, ['pkwt', 'mitra_trainer'], true);

        $data = $request->validate([
            'role' => ['required', 'in:trainer,hr,finance,developer,management'],
            'employee_code' => ['nullable', 'string', 'max:30', Rule::unique('employee_profiles', 'employee_code')],
            'join_date' => ['required', 'date_format:Y-m-d'],
            'ptkp_status' => ['sometimes', Rule::in(EmployeeProfile::PTKP_STATUSES)],
            'base_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'contract_number' => ['nullable', 'string', 'max:60', Rule::unique('employment_contracts', 'contract_number')],
            'contract_end_date' => [$needsEnd ? 'required_with:contract_number' : 'nullable', 'nullable', 'date_format:Y-m-d', 'after_or_equal:join_date'],
            'create_contract' => ['sometimes', 'boolean'],
        ]);

        if (empty($data['employee_code'])) {
            $data['employee_code'] = CodeGenerator::employee($application->branch_id);
        }
        if (empty($data['contract_number']) && ($request->boolean('create_contract') || ! empty($data['contract_end_date']))) {
            $data['contract_number'] = CodeGenerator::contract($posting->employment_type, $application->branch_id);
        }

        [$user, $employee] = DB::transaction(function () use ($actor, $application, $posting, $data, $existingParentUser, $normEmail) {
            if ($existingParentUser) {
                $user = $existingParentUser;
                $user->update(['branch_scope' => $user->branch_scope ?: 'assigned']);
                $user->assignRole($data['role']); // Preserves existing 'parent' role!
                $user->branches()->syncWithoutDetaching([$application->branch_id]);
            } else {
                $user = User::create([
                    'name' => $application->applicant_name,
                    'email' => $normEmail,
                    'phone' => $application->phone,
                    'password' => Hash::make(Str::random(24)),
                    'has_password' => false,
                    'is_active' => true,
                    'branch_scope' => 'assigned',
                ]);
                $user->assignRole($data['role']);
                $user->branches()->sync([$application->branch_id]);
            }

            $employee = EmployeeProfile::create([
                'user_id' => $user->id,
                'branch_id' => $application->branch_id,
                'department_id' => $posting->department_id,
                'job_position_id' => $posting->job_position_id,
                'employee_code' => $data['employee_code'],
                'employment_type' => $posting->employment_type,
                'employment_status' => 'probation',
                'join_date' => $data['join_date'],
                'ptkp_status' => $data['ptkp_status'] ?? 'TK/0',
            ]);

            $salary = (float) ($data['base_salary'] ?? 0);
            if (! empty($data['contract_number'])) {
                EmploymentContract::create([
                    'employee_profile_id' => $employee->id,
                    'contract_number' => $data['contract_number'],
                    'contract_type' => $posting->employment_type,
                    'start_date' => $data['join_date'],
                    'end_date' => $data['contract_end_date'] ?? null,
                    'base_salary' => $salary,
                    'status' => 'active',
                    'created_by' => $actor->id,
                ]);
            }

            if ($salary > 0) {
                SalaryStructure::create([
                    'employee_profile_id' => $employee->id,
                    'base_salary' => $salary,
                    'bpjs_kesehatan_enrolled' => $posting->employment_type !== 'mitra_trainer',
                    'bpjs_tk_enrolled' => $posting->employment_type !== 'mitra_trainer',
                    'effective_date' => $data['join_date'],
                ]);
            }

            $application->update([
                'stage' => 'hired',
                'reviewed_by' => $actor->id,
                'hired_user_id' => $user->id,
                'hired_employee_profile_id' => $employee->id,
                'hired_at' => now(),
            ]);

            return [$user, $employee];
        });

        // Send SPA password setup link only for brand-new accounts (existing parents keep their password).
        if (! $existingParentUser) {
            Password::sendResetLink(['email' => $user->email]);
        }

        return response()->json([
            'data' => [
                'application' => (new JobApplicationResource($application->fresh()->load(['jobPosting:id,slug,title,employment_type', 'branch:id,name', 'reviewer:id,name'])))->resolve(),
                'user_id' => $user->id,
                'employee_profile_id' => $employee->id,
                'employee_code' => $employee->employee_code,
            ],
        ], 201);
    }
}
