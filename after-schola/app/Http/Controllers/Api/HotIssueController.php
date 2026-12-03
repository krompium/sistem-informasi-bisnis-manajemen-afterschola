<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\HotIssueResource;
use App\Models\HotIssue;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class HotIssueController extends Controller
{
    /**
     * Daftar semua hot issue (untuk halaman kelola — Management).
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', HotIssue::class);

        $issues = HotIssue::manageableBy($request->user())
            ->with(['creator', 'branch:id,name'])
            ->latest()->get();

        return HotIssueResource::collection($issues);
    }

    /**
     * Hot issue aktif yang BELUM ditutup user login — dipakai untuk popup setelah login,
     * di semua dashboard/role.
     */
    public function active(Request $request)
    {
        $issues = HotIssue::visibleTo($request->user())
            ->with(['creator', 'branch:id,name'])
            ->activeAndUndismissedFor($request->user()->id)
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'warning' THEN 2 WHEN 'info' THEN 3 ELSE 4 END")
            ->latest()
            ->get();

        return HotIssueResource::collection($issues);
    }

    public function store(Request $request)
    {
        $this->authorize('create', HotIssue::class);

        $actor = $request->user();
        $branchId = $this->resolveBranchId($actor, $request->input('branch_id'), true);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string'],
            'severity' => ['required', 'in:info,warning,critical'],
            'expires_at' => ['nullable', 'date'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        $issue = HotIssue::create([
            ...$data,
            'branch_id' => $branchId,
            'is_active' => true,
            'created_by' => $actor->id,
        ]);

        return (new HotIssueResource($issue->load(['creator', 'branch:id,name'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, HotIssue $hotIssue)
    {
        $this->authorize('update', $hotIssue);

        if ($request->exists('branch_id')) {
            $resolvedBranch = $this->resolveBranchId($request->user(), $request->input('branch_id'), true);
        }

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'message' => ['sometimes', 'required', 'string'],
            'severity' => ['sometimes', 'required', 'in:info,warning,critical'],
            'is_active' => ['sometimes', 'boolean'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ]);

        if ($request->exists('branch_id')) {
            $data['branch_id'] = $resolvedBranch;
        }

        $hotIssue->update($data);

        return new HotIssueResource($hotIssue->load(['creator', 'branch:id,name']));
    }

    public function destroy(Request $request, HotIssue $hotIssue)
    {
        $this->authorize('delete', $hotIssue);

        $hotIssue->delete();

        return response()->json(['message' => 'Hot issue dihapus.']);
    }

    /**
     * Tutup popup untuk user login saat ini — tidak akan muncul lagi untuk dia.
     */
    public function dismiss(Request $request, HotIssue $hotIssue)
    {
        $this->authorize('dismiss', $hotIssue);

        $hotIssue->dismissals()->firstOrCreate(
            ['user_id' => $request->user()->id],
            ['dismissed_at' => now()],
        );

        return response()->json(['message' => 'Ditandai sudah dibaca.']);
    }

    /** Enforce branch isolation before validation: foreign branch => 404, missing branch for multi-branch staff => 422. */
    private function resolveBranchId($actor, mixed $rawBranchId, bool $defaultSingleBranch): ?int
    {
        if ($rawBranchId !== null && $rawBranchId !== '') {
            $branchId = (int) $rawBranchId;
            if (! $actor->hasAllBranches() && ! $actor->handlesBranch($branchId)) {
                abort(404);
            }

            return $branchId;
        }

        if ($actor->hasAllBranches()) {
            return null;
        }

        $branches = $actor->accessibleBranchIds();
        if ($defaultSingleBranch && count($branches) === 1) {
            return $branches[0];
        }

        throw ValidationException::withMessages(['branch_id' => ['Pilih cabang tujuan untuk pengumuman ini.']]);
    }
}
