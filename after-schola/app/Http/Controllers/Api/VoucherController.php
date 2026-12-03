<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Voucher;
use App\Support\AuditLogger;
use App\Support\CodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Management CRUD for promotional vouchers and sibling discounts (branch-scoped). */
class VoucherController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $vouchers = Voucher::visibleTo($request->user())
            ->with(['branch:id,name', 'program:id,name'])
            ->latest('id')
            ->get();

        return response()->json(['data' => $vouchers]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        $rawBranch = $request->input('branch_id');
        if (is_numeric($rawBranch) && Branch::whereKey((int) $rawBranch)->exists() && ! $actor->handlesBranch((int) $rawBranch)) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'program_id' => ['nullable', 'integer', Rule::exists('programs', 'id')],
            'code' => ['nullable', 'string', 'max:40', Rule::unique('vouchers', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'discount_type' => ['required', Rule::in(Voucher::DISCOUNT_TYPES)],
            'discount_value' => ['required', 'numeric', 'min:1', 'max:99999999'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'min_purchase_amount' => ['sometimes', 'numeric', 'min:0'],
            'is_sibling_only' => ['sometimes', 'boolean'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($data['discount_type'] === 'percent' && (float) $data['discount_value'] > 100) {
            throw ValidationException::withMessages(['discount_value' => ['Diskon persentase tidak boleh melebihi 100%.']]);
        }

        $branchId = $data['branch_id'] ?? null;
        if ($branchId === null && ! $actor->hasAllBranches()) {
            $branches = $actor->accessibleBranchIds();
            if (count($branches) === 1) {
                $branchId = $branches[0];
            } else {
                throw ValidationException::withMessages(['branch_id' => ['Pilih cabang untuk voucher ini.']]);
            }
        }

        $voucher = Voucher::create([
            ...$data,
            'branch_id' => $branchId,
            'code' => (! empty($data['code']) && $actor->hasRole('management')) ? Str::upper(trim($data['code'])) : CodeGenerator::voucher($data['name']),
            'created_by' => $actor->id,
        ]);

        AuditLogger::record($request, 'voucher.created', 'Voucher', $voucher->id, "Membuat voucher {$voucher->code} ({$voucher->name})", $voucher->branch_id);

        return response()->json(['data' => $voucher->load(['branch:id,name', 'program:id,name'])], 201);
    }

    public function update(Request $request, Voucher $voucher): JsonResponse
    {
        $this->ensureAccess($request->user(), $voucher);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'discount_type' => ['sometimes', 'required', Rule::in(Voucher::DISCOUNT_TYPES)],
            'discount_value' => ['sometimes', 'required', 'numeric', 'min:1', 'max:99999999'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'min_purchase_amount' => ['sometimes', 'numeric', 'min:0'],
            'is_sibling_only' => ['sometimes', 'boolean'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date_format:Y-m-d'],
            'ends_at' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $voucher->update($data);
        AuditLogger::record($request, 'voucher.updated', 'Voucher', $voucher->id, "Memperbarui voucher {$voucher->code}", $voucher->branch_id);

        return response()->json(['data' => $voucher->fresh()->load(['branch:id,name', 'program:id,name'])]);
    }

    public function destroy(Request $request, Voucher $voucher)
    {
        $this->ensureAccess($request->user(), $voucher);
        if ($voucher->used_count > 0 || $voucher->invoices()->exists()) {
            throw ValidationException::withMessages(['voucher' => ['Voucher sudah pernah dipakai. Nonaktifkan saja daripada menghapus.']]);
        }

        $code = $voucher->code;
        $branchId = $voucher->branch_id;
        $id = $voucher->id;
        $voucher->delete();
        AuditLogger::record($request, 'voucher.deleted', 'Voucher', $id, "Menghapus voucher {$code}", $branchId);

        return response()->noContent();
    }

    private function ensureAccess($actor, Voucher $voucher): void
    {
        if ($actor->hasAllBranches()) {
            return;
        }
        if ($voucher->branch_id === null || ! $actor->handlesBranch($voucher->branch_id)) {
            abort(404);
        }
    }
}
