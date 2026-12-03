<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParentScheduleResource;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\StudentAbsenceNotice;
use App\Support\OperationalPolicy;
use Illuminate\Http\Request;

/**
 * Portal Orang Tua (ORT-10 + Patch 15 + B-03 multi-sibling fix): jadwal aktif, link online, & izin anak.
 */
class ParentScheduleController extends Controller
{
    private const SESSIONS_PER_CLASS = 30;

    public function index(Request $request)
    {
        $enrollments = Enrollment::where('status', 'aktif')
            ->whereHas('student', fn ($q) => $q->where('parent_id', $request->user()->id))
            ->with('student:id,name', 'classGroup.program:id,name', 'classGroup.level:id,name', 'classGroup.branch:id,name', 'classGroup.assignments.trainer:id,name')
            ->get();

        $sessions = ClassSession::whereIn('class_group_id', $enrollments->pluck('class_group_id'))
            ->whereDate('date', '>=', now(config('app.display_timezone'))->toDateString())
            ->with('trainer:id,name')
            ->orderBy('date')->orderBy('start_time')
            ->get()
            ->groupBy('class_group_id');

        foreach ($enrollments as $enrollment) {
            $enrollment->setRelation('upcomingSessions', ($sessions[$enrollment->class_group_id] ?? collect())->take(self::SESSIONS_PER_CLASS)->values());
        }

        $allSessions = $sessions->flatten();
        $studentIds = $enrollments->pluck('student_id')->unique()->values();
        $notices = StudentAbsenceNotice::where('parent_id', $request->user()->id)
            ->whereIn('class_session_id', $allSessions->pluck('id'))
            ->whereIn('student_id', $studentIds)
            ->get()
            ->keyBy(fn (StudentAbsenceNotice $n) => $n->class_session_id.':'.$n->student_id);

        $sessionExtras = [];
        $enrollmentStudents = [];
        foreach ($enrollments as $enrollment) {
            $enrollmentStudents[(string) $enrollment->id] = $enrollment->student_id;
            foreach ($enrollment->upcomingSessions as $s) {
                $key = $s->id.':'.$enrollment->student_id;
                $notice = $notices->get($key);
                $sessionExtras[$key] = [
                    'enrollment_id' => $enrollment->id,
                    'student_id' => $enrollment->student_id,
                    'meeting_url' => $s->meeting_url,
                    'material_url' => $s->material_url,
                    'absence_notice' => $notice ? [
                        'id' => $notice->id,
                        'reason_type' => $notice->reason_type,
                        'reason' => $notice->reason,
                        'status' => $notice->status,
                    ] : null,
                ];
            }
        }

        return ParentScheduleResource::collection($enrollments)->additional(['meta' => [
            'session_extras' => $sessionExtras,
            'enrollment_students' => $enrollmentStudents,
            'policy' => [
                'makeup_credit_notice_hours' => OperationalPolicy::makeupCreditNoticeHours(),
                'max_makeup_credits_per_cycle' => OperationalPolicy::maxMakeupCreditsPerCycle(),
            ],
        ]]);
    }
}
