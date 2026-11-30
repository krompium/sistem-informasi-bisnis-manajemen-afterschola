<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\JobPosting;
use App\Models\Program;
use App\Models\Student;
use App\Models\TrialSlot;
use App\Support\BrandStudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

/** Live data feed for the public commercial landing page (Brand Global, Promo Banners, Programs, Branches, Careers). */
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
            ->get(['id', 'code', 'name', 'address', 'photo_path', 'maps_url', 'operating_hours', 'whatsapp_number']);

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

        $brand = BrandStudio::brand();

        return response()->json([
            'data' => [
                'brand' => BrandStudio::serializeBrand($brand),
                'banners' => BrandStudio::activePublicBanners(),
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
                    'cluster' => $p->cluster,
                    'age_range' => $p->age_range,
                    'tipe' => $p->tipe,
                    'description' => $p->description,
                    'cover_image_url' => $p->cover_image_path ? Storage::disk('public')->url($p->cover_image_path) : null,
                    'syllabus_pdf_url' => $p->syllabus_pdf_path ? Storage::disk('public')->url($p->syllabus_pdf_path) : null,
                    'promo_video_url' => $p->promo_video_url,
                    'price' => (float) $p->price,
                    'sessions_quota' => (int) ($p->sessions_quota ?? 8),
                    'duration_minutes' => (int) ($p->duration_minutes ?? 90),
                    'tools_used' => $p->tools_used,
                    'capstone_project' => $p->capstone_project,
                    'levels' => $p->levels->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
                    'upcoming_slots_count' => (int) ($openSlotsByProgram[$p->id] ?? 0),
                ])->values(),
                'branches' => $branches->map(fn (Branch $b) => [
                    'id' => $b->id,
                    'code' => $b->code,
                    'name' => $b->name,
                    'address' => $b->address,
                    'photo_url' => $b->photo_path ? Storage::disk('public')->url($b->photo_path) : null,
                    'maps_url' => $b->maps_url,
                    'operating_hours' => $b->operating_hours,
                    'whatsapp_number' => $b->whatsapp_number,
                ])->values(),
                'careers' => $careers,
            ],
        ]);
    }
}
