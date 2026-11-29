<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\JobPosting;
use App\Models\ProgressNote;
use App\Models\TrialSlot;
use Illuminate\Http\JsonResponse;

/** Public SEO branch detail page (/cabang/:code): address, coords, live trial slots, open careers & student works. */
class PublicBranchController extends Controller
{
    public function show(string $code): JsonResponse
    {
        $branch = Branch::where('is_active', true)
            ->whereRaw('UPPER(code) = ?', [strtoupper(trim($code))])
            ->firstOrFail();

        $slots = TrialSlot::bookable()
            ->where('branch_id', $branch->id)
            ->with('program:id,name,jenjang,tipe,price')
            ->withCount('leads')
            ->orderBy('starts_at')
            ->limit(20)
            ->get()
            ->map(fn (TrialSlot $s) => [
                'id' => $s->id,
                'starts_at' => $s->starts_at?->toISOString(),
                'remaining' => max(0, (int) $s->capacity - (int) $s->leads_count),
                'program' => $s->program ? ['id' => $s->program->id, 'name' => $s->program->name, 'jenjang' => $s->program->jenjang, 'price' => (float) $s->program->price] : null,
            ])->values();

        $careers = JobPosting::publiclyOpen()
            ->where('branch_id', $branch->id)
            ->orderByDesc('published_at')
            ->limit(6)
            ->get(['slug', 'title', 'employment_type', 'work_mode']);

        $portfolios = ProgressNote::where('is_featured_portfolio', true)
            ->whereNotNull('project_title')
            ->whereHas('classSession.classGroup', fn ($g) => $g->where('branch_id', $branch->id))
            ->with(['student:id,name', 'classSession.classGroup.program:id,name,jenjang', 'classSession.classGroup.level:id,name', 'classSession.classGroup.branch:id,code,name'])
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (ProgressNote $n) => PublicPortfolioController::serializePublic($n))
            ->values();

        return response()->json([
            'data' => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'address' => $branch->address,
                'latitude' => $branch->latitude,
                'longitude' => $branch->longitude,
                'upcoming_trial_slots' => $slots,
                'careers' => $careers,
                'portfolios' => $portfolios,
            ],
        ]);
    }
}
