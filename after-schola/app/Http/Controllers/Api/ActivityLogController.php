<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Audit trail listing (SYS-06) scoped by branch. */
class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ActivityLog::visibleTo($request->user())
            ->with(['actor:id,name,email', 'branch:id,name'])
            ->latest('created_at')
            ->latest('id');

        if ($request->filled('action')) {
            $query->where('action', $request->query('action'));
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('summary', 'like', $like)->orWhere('action', 'like', $like));
        }

        $logs = $query->paginate(min($request->integer('per_page', 30), 100));

        return response()->json([
            'data' => collect($logs->items())->map(fn (ActivityLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'subject_type' => $l->subject_type,
                'subject_id' => $l->subject_id,
                'summary' => $l->summary,
                'ip_address' => $l->ip_address,
                'actor' => $l->actor ? ['id' => $l->actor->id, 'name' => $l->actor->name, 'email' => $l->actor->email] : null,
                'branch' => $l->branch ? ['id' => $l->branch->id, 'name' => $l->branch->name] : null,
                'created_at' => $l->created_at?->toISOString(),
            ])->values(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
            ],
        ]);
    }
}
