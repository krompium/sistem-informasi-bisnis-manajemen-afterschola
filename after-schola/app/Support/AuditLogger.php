<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Http\Request;

class AuditLogger
{
    public static function record(
        Request $request,
        string $action,
        string $subjectType,
        ?int $subjectId,
        string $summary,
        ?int $branchId = null,
    ): ActivityLog {
        return ActivityLog::create([
            'branch_id' => $branchId,
            'actor_id' => $request->user()?->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'summary' => mb_substr($summary, 0, 500),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
            'created_at' => now(),
        ]);
    }
}
