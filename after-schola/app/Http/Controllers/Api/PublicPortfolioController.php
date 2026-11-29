<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProgressNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Public Student Project Portfolio Showcase (/karya) with privacy-safe display names (first name + initial). */
class PublicPortfolioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ProgressNote::where('is_featured_portfolio', true)
            ->whereNotNull('project_title')
            ->with(['student:id,name', 'classSession.classGroup.program:id,name,jenjang', 'classSession.classGroup.level:id,name', 'classSession.classGroup.branch:id,code,name'])
            ->latest('id');

        if ($request->filled('category')) {
            $query->where('portfolio_category', $request->query('category'));
        }
        if ($request->filled('program_id')) {
            $pid = $request->integer('program_id');
            $query->whereHas('classSession.classGroup', fn ($g) => $g->where('program_id', $pid));
        }
        if ($q = trim((string) $request->query('search', ''))) {
            $query->where('project_title', 'like', '%'.$q.'%');
        }

        $items = $query->limit(48)->get()->map(fn (ProgressNote $n) => self::serializePublic($n))->values();

        return response()->json([
            'data' => $items,
            'meta' => ['categories' => ProgressNote::PORTFOLIO_CATEGORIES],
        ]);
    }

    /** Management toggle to feature/unfeature a student project note on the public showcase. */
    public function toggleFeature(Request $request, ProgressNote $progressNote): JsonResponse
    {
        $branchId = $progressNote->classSession?->classGroup?->branch_id;
        if ($branchId && ! $request->user()->handlesBranch($branchId)) {
            abort(404);
        }

        $data = $request->validate([
            'is_featured_portfolio' => ['required', 'boolean'],
            'portfolio_category' => ['nullable', Rule::in(ProgressNote::PORTFOLIO_CATEGORIES)],
            'project_title' => ['sometimes', 'nullable', 'string', 'max:160'],
        ]);

        $progressNote->update($data);

        return response()->json(['data' => self::serializePublic($progressNote->fresh()->load(['student:id,name', 'classSession.classGroup.program:id,name,jenjang', 'classSession.classGroup.level:id,name', 'classSession.classGroup.branch:id,code,name']))]);
    }

    /** Mask student surname for child privacy (UU PDP): "Hana Wijaya" -> "Hana W." */
    public static function maskChildName(?string $fullName): string
    {
        $parts = preg_split('/\s+/', trim((string) $fullName)) ?: [];
        if (count($parts) === 0 || $parts[0] === '') {
            return 'Siswa After Schola';
        }
        if (count($parts) === 1) {
            return $parts[0];
        }

        return $parts[0].' '.mb_strtoupper(mb_substr($parts[1], 0, 1)).'.';
    }

    /** @return array<string, mixed> */
    public static function serializePublic(ProgressNote $n): array
    {
        $group = $n->classSession?->classGroup;

        return [
            'id' => $n->id,
            'student_display_name' => self::maskChildName($n->student?->name),
            'project_title' => $n->project_title,
            'project_url' => $n->project_url,
            'portfolio_category' => $n->portfolio_category ?: 'lainnya',
            'is_featured_portfolio' => (bool) $n->is_featured_portfolio,
            'image_url' => $n->attachment_path ? Storage::disk('public')->url($n->attachment_path) : null,
            'summary' => mb_substr((string) $n->note, 0, 220),
            'program_name' => $group?->program?->name,
            'jenjang' => $group?->program?->jenjang,
            'level_name' => $group?->level?->name,
            'branch_name' => $group?->branch?->name,
            'branch_code' => $group?->branch?->code,
            'created_at' => $n->created_at?->toDateString(),
        ];
    }
}
