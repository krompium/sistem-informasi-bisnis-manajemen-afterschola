<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReimbursementResource;
use App\Models\Reimbursement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** HR Slice 3: branch-scoped reimbursement review and receipt download. */
class HrReimbursementController extends Controller
{
    public function index(Request $request)
    {
        $query = Reimbursement::visibleTo($request->user())
            ->with(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'reviewer:id,name'])
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('branch_id')) {
            $branchId = $request->integer('branch_id');
            $query->whereHas('employeeProfile', fn ($q) => $q->where('branch_id', $branchId));
        }

        return ReimbursementResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function approve(Request $request, Reimbursement $reimbursement)
    {
        if (! $request->user()->handlesBranch($reimbursement->employeeProfile->branch_id)) {
            abort(404);
        }
        if ($reimbursement->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Klaim reimbursement ini sudah diproses.']]);
        }

        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:500']]);

        $reimbursement->update([
            'status' => 'approved',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'] ?? null,
        ]);

        return new ReimbursementResource($reimbursement->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'reviewer:id,name']));
    }

    public function reject(Request $request, Reimbursement $reimbursement)
    {
        if (! $request->user()->handlesBranch($reimbursement->employeeProfile->branch_id)) {
            abort(404);
        }
        if ($reimbursement->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Klaim reimbursement ini sudah diproses.']]);
        }

        $data = $request->validate(['review_note' => ['required', 'string', 'max:500']]);

        $reimbursement->update([
            'status' => 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'],
        ]);

        return new ReimbursementResource($reimbursement->fresh()->load(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'reviewer:id,name']));
    }

    public function downloadReceipt(Request $request, Reimbursement $reimbursement)
    {
        if (! $request->user()->handlesBranch($reimbursement->employeeProfile->branch_id)) {
            abort(404);
        }
        if (! $reimbursement->receipt_path || ! Storage::disk('local')->exists($reimbursement->receipt_path)) {
            abort(404);
        }

        $ext = pathinfo($reimbursement->receipt_path, PATHINFO_EXTENSION) ?: 'pdf';
        return Storage::disk('local')->download($reimbursement->receipt_path, 'bukti-reimbursement-'.$reimbursement->id.'.'.$ext);
    }
}
