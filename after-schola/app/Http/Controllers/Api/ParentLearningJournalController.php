<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\ProgressNote;
use App\Models\Registration;
use App\Models\StudentAttendance;
use App\Support\OperationalPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Parent Portal (ORT-14 + Patch 15/19/22): attendance history, configurable streak freeze, and project journal. */
class ParentLearningJournalController extends Controller
{
    public function __invoke(Request $request, int $child): JsonResponse
    {
        $lead = Lead::where('parent_id', $request->user()->id)->findOrFail($child);
        $studentIds = Registration::where('lead_id', $lead->id)
            ->whereNotNull('student_id')
            ->pluck('student_id')
            ->unique()
            ->values();

        if ($studentIds->isEmpty()) {
            return response()->json([
                'data' => [
                    'summary' => [
                        'total_sessions' => 0, 'present_count' => 0, 'absent_count' => 0,
                        'excused_count' => 0, 'alpha_count' => 0, 'attendance_rate' => null,
                        'current_streak' => 0, 'best_streak' => 0,
                    ],
                    'attendances' => [],
                    'progress_notes' => [],
                ],
            ]);
        }

        $chronological = StudentAttendance::whereIn('student_id', $studentIds)
            ->whereHas('classSession', fn ($q) => $q->whereNotNull('class_group_id'))
            ->with(['classSession.classGroup:id,name', 'classSession.trainer:id,name'])
            ->get()
            ->sortBy(fn (StudentAttendance $row) => sprintf(
                '%s %s %010d',
                $row->classSession->date->toDateString(),
                substr((string) $row->classSession->start_time, 0, 5),
                $row->id
            ))
            ->values();

        $total = $chronological->count();
        $present = $chronological->where('is_present', true)->count();
        $absent = $total - $present;
        $excused = $chronological->whereIn('attendance_status', ['izin', 'sakit'])->count();
        $alpha = max(0, $absent - $excused);
        $rate = $total > 0 ? (int) round(($present / $total) * 100) : null;

        $freezeExcused = OperationalPolicy::streakFreezeOnExcused();
        $bestStreak = 0;
        $running = 0;
        foreach ($chronological as $row) {
            $st = $row->attendance_status ?: ($row->is_present ? 'hadir' : 'alpha');
            if ($st === 'hadir') {
                $running++;
                $bestStreak = max($bestStreak, $running);
            } elseif (! ($freezeExcused && in_array($st, ['izin', 'sakit'], true))) {
                $running = 0;
            }
        }
        $currentStreak = $running;

        $attendances = $chronological->reverse()->take(50)->values()->map(fn (StudentAttendance $row) => [
            'id' => $row->id,
            'date' => $row->classSession->date->toDateString(),
            'start_time' => $row->classSession->start_time ? substr((string) $row->classSession->start_time, 0, 5) : null,
            'end_time' => $row->classSession->end_time ? substr((string) $row->classSession->end_time, 0, 5) : null,
            'meeting_no' => $row->classSession->meeting_no,
            'mode' => $row->classSession->mode,
            'class_group' => $row->classSession->classGroup?->name,
            'trainer' => $row->classSession->trainer?->name,
            'is_present' => (bool) $row->is_present,
            'attendance_status' => $row->attendance_status ?: ($row->is_present ? 'hadir' : 'alpha'),
            'note' => $row->note,
        ]);

        $notes = ProgressNote::whereIn('student_id', $studentIds)
            ->whereHas('classSession', fn ($q) => $q->whereNotNull('class_group_id'))
            ->with(['classSession.classGroup:id,name', 'trainer:id,name'])
            ->latest('id')
            ->limit(30)
            ->get()
            ->sortByDesc(fn (ProgressNote $note) => sprintf('%s %010d', $note->classSession->date->toDateString(), $note->id))
            ->values()
            ->map(fn (ProgressNote $note) => [
                'id' => $note->id,
                'date' => $note->classSession->date->toDateString(),
                'meeting_no' => $note->classSession->meeting_no,
                'class_group' => $note->classSession->classGroup?->name,
                'trainer' => $note->trainer?->name,
                'note' => $note->note,
                'project_title' => $note->project_title,
                'project_url' => $note->project_url,
                'portfolio_category' => $note->portfolio_category,
                'attachment_url' => $note->attachment_path ? Storage::disk('public')->url($note->attachment_path) : null,
            ]);

        return response()->json([
            'data' => [
                'summary' => [
                    'total_sessions' => $total, 'present_count' => $present, 'absent_count' => $absent,
                    'excused_count' => $excused, 'alpha_count' => $alpha, 'attendance_rate' => $rate,
                    'current_streak' => $currentStreak, 'best_streak' => $bestStreak,
                ],
                'attendances' => $attendances,
                'progress_notes' => $notes,
            ],
        ]);
    }
}
