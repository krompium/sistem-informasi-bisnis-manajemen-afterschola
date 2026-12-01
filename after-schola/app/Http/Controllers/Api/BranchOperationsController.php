<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchRoom;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Models\MakeupClassCredit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Support\CodeGenerator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Management endpoints for Branch Rooms, National Holidays, and Make-Up Class Credits (branch-scoped). */
class BranchOperationsController extends Controller
{
    public function rooms(Request $request): JsonResponse
    {
        $rooms = BranchRoom::visibleTo($request->user())
            ->with('branch:id,code,name')
            ->orderBy('branch_id')->orderBy('name')
            ->get();

        return response()->json(['data' => $rooms]);
    }

    public function storeRoom(Request $request): JsonResponse
    {
        $actor = $request->user();
        $rawBranch = $request->input('branch_id');
        if (is_numeric($rawBranch) && Branch::whereKey((int) $rawBranch)->exists() && ! $actor->handlesBranch((int) $rawBranch)) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'code' => ['nullable', 'string', 'max:24', Rule::unique('branch_rooms', 'code')->where('branch_id', $request->integer('branch_id'))],
            'name' => ['required', 'string', 'max:120'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $code = ! empty($data['code'])
            ? Str::upper(trim($data['code']))
            : CodeGenerator::branchRoom((int) $data['branch_id'], $data['name']);
        $room = BranchRoom::create([...$data, 'code' => $code]);

        return response()->json(['data' => $room->load('branch:id,code,name')], 201);
    }

    public function destroyRoom(Request $request, BranchRoom $room)
    {
        if (! $request->user()->handlesBranch($room->branch_id)) {
            abort(404);
        }
        $room->delete();

        return response()->noContent();
    }

    public function holidays(Request $request): JsonResponse
    {
        $actor = $request->user();
        $query = Holiday::with('branch:id,name')->orderBy('date');
        if (! $actor->hasAllBranches()) {
            $query->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $actor->accessibleBranchIds()));
        }

        return response()->json(['data' => $query->limit(200)->get()]);
    }

    public function storeHoliday(Request $request): JsonResponse
    {
        $actor = $request->user();
        $rawBranch = $request->input('branch_id');
        if (is_numeric($rawBranch) && Branch::whereKey((int) $rawBranch)->exists() && ! $actor->handlesBranch((int) $rawBranch)) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:150'],
            'is_national' => ['sometimes', 'boolean'],
        ]);

        $holiday = Holiday::create([
            ...$data,
            'is_national' => empty($data['branch_id']),
        ]);

        return response()->json(['data' => $holiday->load('branch:id,name')], 201);
    }

    public function destroyHoliday(Request $request, Holiday $holiday)
    {
        $actor = $request->user();
        if ($holiday->branch_id !== null && ! $actor->handlesBranch($holiday->branch_id)) {
            abort(404);
        }
        if ($holiday->branch_id === null && ! $actor->hasAllBranches()) {
            abort(403);
        }
        $holiday->delete();

        return response()->noContent();
    }

    public function makeupCredits(Request $request): JsonResponse
    {
        $credits = MakeupClassCredit::visibleTo($request->user())
            ->with(['student:id,name', 'branch:id,name', 'sourceSession.classGroup:id,name', 'makeupSession.classGroup:id,name'])
            ->orderByRaw("CASE status WHEN 'available' THEN 0 WHEN 'scheduled' THEN 1 ELSE 2 END")
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json(['data' => $credits]);
    }

    public function updateMakeupCredit(Request $request, MakeupClassCredit $credit): JsonResponse
    {
        if (! $request->user()->handlesBranch($credit->branch_id)) {
            abort(404);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(MakeupClassCredit::STATUSES)],
            'makeup_session_id' => ['nullable', 'integer', Rule::exists('class_sessions', 'id')],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($data['makeup_session_id'])) {
            $session = ClassSession::with('classGroup')->findOrFail($data['makeup_session_id']);
            if ((int) $session->classGroup?->branch_id !== (int) $credit->branch_id) {
                abort(404);
            }
        }

        $credit->update([
            ...$data,
            'scheduled_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $credit->fresh()->load(['student:id,name', 'branch:id,name', 'makeupSession.classGroup:id,name'])]);
    }
}
