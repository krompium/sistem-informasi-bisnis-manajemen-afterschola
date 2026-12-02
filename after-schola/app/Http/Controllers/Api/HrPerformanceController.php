<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\KpiTemplateResource;
use App\Http\Resources\PerformanceReviewResource;
use App\Models\EmployeeProfile;
use App\Models\KpiTemplate;
use App\Models\PerformanceReview;
use App\Support\CodeGenerator;
use App\Support\EmployeePerformanceMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** HR Slice 4: KPI templates and employee performance reviews backed by real operational metrics. */
class HrPerformanceController extends Controller
{
    public function templates(Request $request)
    {
        $query = KpiTemplate::with(['department:id,name', 'jobPosition:id,title'])->orderBy('name');
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        return KpiTemplateResource::collection($query->get());
    }

    public function storeTemplate(Request $request)
    {
        $data = $request->validate([
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'job_position_id' => ['nullable', 'integer', Rule::exists('job_positions', 'id')],
            'code' => ['nullable', 'string', 'max:25', Rule::unique('kpi_templates', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'weight_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'max_score' => ['required', 'integer', 'min:1', 'max:1000'],
            'metric_source' => ['required', Rule::in(KpiTemplate::METRIC_SOURCES)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['code'] = ! empty($data['code']) ? strtoupper(trim($data['code'])) : CodeGenerator::kpiTemplate($data['name']);
        $tpl = KpiTemplate::create($data);

        return (new KpiTemplateResource($tpl->load(['department:id,name', 'jobPosition:id,title'])))->response()->setStatusCode(201);
    }

    public function updateTemplate(Request $request, KpiTemplate $template)
    {
        $data = $request->validate([
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'job_position_id' => ['nullable', 'integer', Rule::exists('job_positions', 'id')],
            'code' => ['nullable', 'string', 'max:25', Rule::unique('kpi_templates', 'code')->ignore($template->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'weight_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'max_score' => ['required', 'integer', 'min:1', 'max:1000'],
            'metric_source' => ['required', Rule::in(KpiTemplate::METRIC_SOURCES)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (blank($data['code'] ?? null) || ! $request->user()->hasRole('management')) {
            $data['code'] = $template->code;
        } else {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }
        $template->update($data);

        return new KpiTemplateResource($template->fresh()->load(['department:id,name', 'jobPosition:id,title']));
    }

    public function destroyTemplate(KpiTemplate $template)
    {
        $template->delete();

        return response()->noContent();
    }

    /** Preview real system metrics for an employee before creating/updating a review. */
    public function previewMetrics(Request $request, EmployeeProfile $employee): JsonResponse
    {
        if (! $request->user()->handlesBranch($employee->branch_id)) {
            abort(404);
        }

        $data = $request->validate([
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
        ]);

        $metrics = EmployeePerformanceMetrics::collect($employee, $data['period_start'], $data['period_end']);

        return response()->json(['data' => $metrics]);
    }

    public function reviews(Request $request)
    {
        $query = PerformanceReview::visibleTo($request->user())
            ->with(['employeeProfile.user:id,name', 'employeeProfile.department:id,name', 'employeeProfile.jobPosition:id,title', 'branch:id,name', 'reviewer:id,name', 'scores'])
            ->latest('id');

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        if ($request->filled('period_label')) {
            $query->where('period_label', $request->query('period_label'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return PerformanceReviewResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function storeReview(Request $request)
    {
        $actor = $request->user();
        $rawEmp = $request->input('employee_profile_id');
        if (is_numeric($rawEmp)) {
            $target = EmployeeProfile::find((int) $rawEmp);
            if ($target && ! $actor->handlesBranch($target->branch_id)) {
                abort(404);
            }
        }

        $data = $request->validate([
            'employee_profile_id' => ['required', 'integer', Rule::exists('employee_profiles', 'id')],
            'period_label' => ['required', 'string', 'max:30'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'strengths' => ['nullable', 'string', 'max:2000'],
            'improvements' => ['nullable', 'string', 'max:2000'],
            'goals' => ['nullable', 'string', 'max:2000'],
            'scores' => ['required', 'array', 'min:1'],
            'scores.*.kpi_template_id' => ['nullable', 'integer', Rule::exists('kpi_templates', 'id')],
            'scores.*.kpi_name' => ['required', 'string', 'max:150'],
            'scores.*.weight_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'scores.*.max_score' => ['required', 'integer', 'min:1', 'max:1000'],
            'scores.*.score' => ['required', 'numeric', 'min:0'],
            'scores.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $employee = EmployeeProfile::findOrFail($data['employee_profile_id']);
        $exists = PerformanceReview::where('employee_profile_id', $employee->id)->where('period_label', $data['period_label'])->exists();
        if ($exists) {
            throw ValidationException::withMessages(['period_label' => ['Penilaian kinerja untuk karyawan dan periode ini sudah ada.']]);
        }

        $metrics = EmployeePerformanceMetrics::collect($employee, $data['period_start'], $data['period_end']);
        [$normalizedScores, $finalScore, $rating] = $this->computeScores($data['scores']);

        $review = DB::transaction(function () use ($employee, $actor, $data, $metrics, $normalizedScores, $finalScore, $rating) {
            $review = PerformanceReview::create([
                'employee_profile_id' => $employee->id,
                'branch_id' => $employee->branch_id,
                'reviewer_id' => $actor->id,
                'period_label' => $data['period_label'],
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'status' => 'draft',
                'final_score' => $finalScore,
                'rating' => $rating,
                'strengths' => $data['strengths'] ?? null,
                'improvements' => $data['improvements'] ?? null,
                'goals' => $data['goals'] ?? null,
                ...$metrics,
            ]);
            $review->scores()->createMany($normalizedScores);

            return $review;
        });

        return (new PerformanceReviewResource($review->load(['employeeProfile.user:id,name', 'employeeProfile.department:id,name', 'employeeProfile.jobPosition:id,title', 'branch:id,name', 'reviewer:id,name', 'scores'])))
            ->response()->setStatusCode(201);
    }

    public function showReview(Request $request, PerformanceReview $review)
    {
        if (! $request->user()->handlesBranch($review->branch_id)) {
            abort(404);
        }

        return new PerformanceReviewResource($review->load(['employeeProfile.user:id,name', 'employeeProfile.department:id,name', 'employeeProfile.jobPosition:id,title', 'branch:id,name', 'reviewer:id,name', 'scores']));
    }

    public function updateReview(Request $request, PerformanceReview $review)
    {
        if (! $request->user()->handlesBranch($review->branch_id)) {
            abort(404);
        }
        if ($review->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Penilaian yang sudah difinalisasi tidak dapat diubah.']]);
        }

        $data = $request->validate([
            'strengths' => ['nullable', 'string', 'max:2000'],
            'improvements' => ['nullable', 'string', 'max:2000'],
            'goals' => ['nullable', 'string', 'max:2000'],
            'scores' => ['required', 'array', 'min:1'],
            'scores.*.kpi_template_id' => ['nullable', 'integer', Rule::exists('kpi_templates', 'id')],
            'scores.*.kpi_name' => ['required', 'string', 'max:150'],
            'scores.*.weight_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'scores.*.max_score' => ['required', 'integer', 'min:1', 'max:1000'],
            'scores.*.score' => ['required', 'numeric', 'min:0'],
            'scores.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        [$normalizedScores, $finalScore, $rating] = $this->computeScores($data['scores']);

        DB::transaction(function () use ($review, $data, $normalizedScores, $finalScore, $rating) {
            $review->update([
                'final_score' => $finalScore,
                'rating' => $rating,
                'strengths' => $data['strengths'] ?? null,
                'improvements' => $data['improvements'] ?? null,
                'goals' => $data['goals'] ?? null,
            ]);
            $review->scores()->delete();
            $review->scores()->createMany($normalizedScores);
        });

        return new PerformanceReviewResource($review->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.department:id,name', 'employeeProfile.jobPosition:id,title', 'branch:id,name', 'reviewer:id,name', 'scores']));
    }

    public function finalizeReview(Request $request, PerformanceReview $review)
    {
        if (! $request->user()->handlesBranch($review->branch_id)) {
            abort(404);
        }
        if ($review->status !== 'draft') {
            throw ValidationException::withMessages(['status' => ['Penilaian ini sudah difinalisasi.']]);
        }

        $review->update([
            'status' => 'finalized',
            'finalized_at' => now(),
        ]);

        return new PerformanceReviewResource($review->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.department:id,name', 'employeeProfile.jobPosition:id,title', 'branch:id,name', 'reviewer:id,name', 'scores']));
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: float, 2: string} */
    private function computeScores(array $rawScores): array
    {
        $totalWeight = 0;
        foreach ($rawScores as $idx => $row) {
            if ((float) $row['score'] > (float) $row['max_score']) {
                throw ValidationException::withMessages(["scores.{$idx}.score" => ['Skor melebihi batas maksimum kriteria KPI.']]);
            }
            $totalWeight += (int) $row['weight_percent'];
        }

        $rows = [];
        $weightedSum = 0.0;
        foreach ($rawScores as $row) {
            $weight = (int) $row['weight_percent'];
            $max = (int) $row['max_score'];
            $score = (float) $row['score'];
            $pct = $max > 0 ? ($score / $max) * 100.0 : 0.0;
            $contribution = $totalWeight > 0 ? round($pct * ($weight / $totalWeight), 2) : 0.0;
            $weightedSum += $contribution;
            $rows[] = [
                'kpi_template_id' => $row['kpi_template_id'] ?? null,
                'kpi_name' => $row['kpi_name'],
                'weight_percent' => $weight,
                'max_score' => $max,
                'score' => $score,
                'weighted_score' => $contribution,
                'note' => $row['note'] ?? null,
            ];
        }

        $finalScore = round($weightedSum, 2);
        return [$rows, $finalScore, PerformanceReview::ratingFor($finalScore)];
    }
}
