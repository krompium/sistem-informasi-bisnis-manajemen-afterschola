<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\JobPosting;
use App\Models\Program;
use App\Models\Student;
use App\Models\TrialSlot;
use Illuminate\Http\JsonResponse;

/** Live data feed for the redesigned public commercial landing page (no auth). */
class PublicPortalController extends Controller
{
    public function summary(): JsonResponse
    {
        $programs = Program::where('is_active', true)
            ->with(['levels' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('name')
            ->get();

        $openSlotsByProgram = TrialSlot::bookable()
            ->selectRaw('program_id, COUNT(*) as total')
            ->groupBy('program_id')
            ->pluck('total', 'program_id');

        $branches = Branch::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address']);

        $careers = JobPosting::publiclyOpen()
            ->with('branch:id,name')
            ->orderByDesc('published_at')
            ->limit(3)
            ->get()
            ->map(fn (JobPosting $j) => [
                'slug' => $j->slug,
                'title' => $j->title,
                'employment_type' => $j->employment_type,
                'work_mode' => $j->work_mode,
                'branch' => $j->branch?->name,
            ]);

        return response()->json([
            'data' => [
                'stats' => [
                    'programs_count' => $programs->count(),
                    'branches_count' => $branches->count(),
                    'upcoming_trial_slots' => (int) $openSlotsByProgram->sum(),
                    'open_careers_count' => JobPosting::publiclyOpen()->count(),
                    'students_count' => Student::count(),
                ],
                'programs' => $programs->map(fn (Program $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'jenjang' => $p->jenjang,
                    'tipe' => $p->tipe,
                    'description' => $p->description,
                    'price' => (float) $p->price,
                    'levels' => $p->levels->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
                    'upcoming_slots_count' => (int) ($openSlotsByProgram[$p->id] ?? 0),
                ])->values(),
                'branches' => $branches,
                'careers' => $careers,
            ],
        ]);
    }
}
