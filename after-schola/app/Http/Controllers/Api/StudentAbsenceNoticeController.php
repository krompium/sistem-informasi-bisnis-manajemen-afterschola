<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\MakeupClassCredit;
use App\Models\Student;
use App\Models\StudentAbsenceNotice;
use App\Support\OperationalPolicy;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Parent child absence notice submission (+ configurable Make-Up Class Credit notice window & expiry). */
class StudentAbsenceNoticeController extends Controller
{
    public function storeByParent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'class_session_id' => ['required', 'integer', Rule::exists('class_sessions', 'id')],
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'reason_type' => ['required', Rule::in(StudentAbsenceNotice::REASON_TYPES)],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $student = Student::where('parent_id', $request->user()->id)->findOrFail($data['student_id']);
        $session = ClassSession::whereNotNull('class_group_id')->with('classGroup')->findOrFail($data['class_session_id']);

        $enrolled = Enrollment::where('student_id', $student->id)
            ->where('class_group_id', $session->class_group_id)
            ->where('status', 'aktif')
            ->exists();
        if (! $enrolled) {
            abort(404);
        }
        if ($session->is_locked) {
            throw ValidationException::withMessages(['class_session_id' => ['Sesi sudah dikunci sehingga izin tidak dapat dikirim.']]);
        }

        $notice = StudentAbsenceNotice::updateOrCreate(
            ['class_session_id' => $session->id, 'student_id' => $student->id],
            [
                'parent_id' => $request->user()->id,
                'reason_type' => $data['reason_type'],
                'reason' => $data['reason'],
                'status' => 'submitted',
            ]
        );

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $noticeHours = OperationalPolicy::makeupCreditNoticeHours();
        $expiryDays = OperationalPolicy::makeupCreditExpiryDays();
        $sessionStart = Carbon::parse($session->date->toDateString().' '.substr((string) ($session->start_time ?: '09:00'), 0, 5), $tz);
        $makeupCredit = null;
        if (now($tz)->lte($sessionStart->copy()->subHours($noticeHours))) {
            $makeupCredit = MakeupClassCredit::firstOrCreate(
                ['absence_notice_id' => $notice->id],
                [
                    'student_id' => $student->id,
                    'branch_id' => $session->classGroup->branch_id,
                    'source_session_id' => $session->id,
                    'status' => 'available',
                    'expires_at' => now($tz)->addDays($expiryDays)->toDateString(),
                    'notes' => 'Kredit pengganti otomatis (izin '.$data['reason_type'].' H-'.$noticeHours.' jam)',
                ]
            );
        }

        return response()->json([
            'data' => $notice,
            'makeup_credit_granted' => (bool) $makeupCredit,
            'makeup_credit_id' => $makeupCredit?->id,
        ], 201);
    }

    public function indexForSession(Request $request, ClassSession $classSession): JsonResponse
    {
        $this->authorize('viewRegular', $classSession);

        $notices = $classSession->absenceNotices()->with(['student:id,name', 'parent:id,name'])->get()->map(fn (StudentAbsenceNotice $n) => [
            'id' => $n->id,
            'student_id' => $n->student_id,
            'student_name' => $n->student?->name,
            'parent_name' => $n->parent?->name,
            'reason_type' => $n->reason_type,
            'reason' => $n->reason,
            'status' => $n->status,
        ]);

        return response()->json(['data' => $notices]);
    }
}
