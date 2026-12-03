<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\LearningModule;
use App\Models\ModuleSubmission;
use App\Models\ProgressNote;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentPortalToken;
use App\Support\ParentNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Isolated Student Portal (Code + 6-digit PIN): Schedule, Online Link, LMS Modules & Project Submission only. */
class StudentPortalController extends Controller
{
    /** Parent configures or disables their child Student Portal PIN. */
    public function configurePinByParent(Request $request, Student $student): JsonResponse
    {
        if ((int) $student->parent_id !== (int) $request->user()->id) {
            abort(404);
        }

        $data = $request->validate([
            'pin_enabled' => ['required', 'boolean'],
            'pin' => ['nullable', 'required_if:pin_enabled,true', 'digits:6'],
        ], [
            'pin.digits' => 'PIN siswa harus terdiri dari tepat 6 angka.',
        ]);

        $code = $student->ensureStudentCode();
        $updates = ['pin_enabled' => (bool) $data['pin_enabled']];
        if (! empty($data['pin'])) {
            $updates['pin_hash'] = Hash::make($data['pin']);
        }
        $student->update($updates);

        if (! $data['pin_enabled']) {
            StudentPortalToken::where('student_id', $student->id)->delete();
        }

        return response()->json([
            'data' => [
                'student_id' => $student->id,
                'student_name' => $student->name,
                'student_code' => $code,
                'pin_enabled' => (bool) $student->pin_enabled,
            ],
        ]);
    }

    /** Public student login with student_code + 6-digit PIN. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_code' => ['required', 'string', 'max:24'],
            'pin' => ['required', 'digits:6'],
        ]);

        $student = Student::whereRaw('UPPER(student_code) = ?', [strtoupper(trim($data['student_code']))])->first();
        if (! $student || ! $student->pin_enabled || ! $student->pin_hash || ! Hash::check($data['pin'], $student->pin_hash)) {
            throw ValidationException::withMessages(['student_code' => ['Kode siswa atau PIN salah, atau akses portal siswa belum diaktifkan orang tua.']]);
        }

        $plain = 'std_'.Str::random(48);
        StudentPortalToken::create([
            'student_id' => $student->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(7),
        ]);

        return response()->json([
            'token' => $plain,
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'student_code' => $student->student_code,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->attributes->get('student_portal_token');
        $token?->delete();

        return response()->json(['message' => 'Berhasil keluar dari Portal Siswa.']);
    }

    /** Student dashboard payload: active classes, upcoming sessions, LMS modules, streak & projects (zero billing data). */
    public function overview(Request $request): JsonResponse
    {
        /** @var Student $student */
        $student = $request->attributes->get('student_portal_student');
        $today = now(config('app.display_timezone'))->toDateString();

        $enrollments = Enrollment::where('student_id', $student->id)
            ->where('status', 'aktif')
            ->with(['classGroup.program:id,name,sessions_quota', 'classGroup.level:id,name', 'classGroup.branch:id,name'])
            ->get();

        $groupIds = $enrollments->pluck('class_group_id')->all();
        $upcoming = ClassSession::whereIn('class_group_id', $groupIds)
            ->whereDate('date', '>=', now(config('app.display_timezone'))->subDays(7)->toDateString())
            ->with(['classGroup:id,name', 'trainer:id,name', 'branchRoom:id,name'])
            ->orderBy('date')->orderBy('start_time')
            ->limit(25)
            ->get()
            ->map(fn (ClassSession $s) => [
                'id' => $s->id,
                'date' => $s->date->toDateString(),
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'meeting_no' => $s->meeting_no,
                'mode' => $s->mode,
                'room' => $s->branchRoom?->name,
                'class_name' => $s->classGroup?->name,
                'trainer' => $s->trainer?->name,
                'meeting_url' => $s->meeting_url,
                'material_url' => $s->material_url,
            ])->values();

        $levelIds = $enrollments->pluck('classGroup.level_id')->filter()->unique()->values();
        $modulesByLevel = LearningModule::whereIn('program_level_id', $levelIds)
            ->where('is_published', true)->orderBy('sort_order')->orderBy('id')->get()->groupBy('program_level_id');
        $subsByKey = ModuleSubmission::whereIn('enrollment_id', $enrollments->pluck('id'))->get()
            ->keyBy(fn (ModuleSubmission $s) => $s->enrollment_id.':'.$s->learning_module_id);

        $classes = $enrollments->map(function (Enrollment $e) use ($modulesByLevel, $subsByKey) {
            $modules = ($modulesByLevel->get($e->classGroup->level_id) ?? collect())->map(function (LearningModule $m) use ($e, $subsByKey) {
                $sub = $subsByKey->get($e->id.':'.$m->id);
                return [
                    'id' => $m->id, 'sort_order' => $m->sort_order, 'title' => $m->title,
                    'summary' => $m->summary, 'tools_used' => $m->tools_used,
                    'material_url' => $m->material_url,
                    'video_url' => $m->video_url,
                    'slide_pdf_url' => $m->slide_pdf_path ? Storage::disk('public')->url($m->slide_pdf_path) : null,
                    'starter_file_url' => $m->starter_file_path ? Storage::disk('public')->url($m->starter_file_path) : null,
                    'assignment_prompt' => $m->assignment_prompt,
                    'submission' => $sub ? [
                        'id' => $sub->id, 'submission_url' => $sub->submission_url,
                        'attachment_url' => $sub->attachmentUrl(), 'status' => $sub->status,
                        'score' => $sub->score, 'trainer_feedback' => $sub->trainer_feedback,
                    ] : null,
                ];
            })->values();
            return [
                'enrollment_id' => $e->id, 'class_name' => $e->classGroup?->name,
                'program_name' => $e->classGroup?->program?->name, 'level_name' => $e->classGroup?->level?->name,
                'branch_name' => $e->classGroup?->branch?->name, 'modules' => $modules,
            ];
        })->values();

        $presentCount = StudentAttendance::where('student_id', $student->id)->where('is_present', true)->count();
        $noteProjects = ProgressNote::where('student_id', $student->id)->whereNotNull('project_title')->latest('id')->limit(12)->get()
            ->map(fn (ProgressNote $n) => [
                'id' => 'note-'.$n->id, 'project_title' => $n->project_title, 'project_url' => $n->project_url,
                'category' => $n->portfolio_category ?: 'karya', 'attachment_url' => $n->attachment_path ? Storage::disk('public')->url($n->attachment_path) : null,
            ]);
        $lmsProjects = ModuleSubmission::where('student_id', $student->id)
            ->with('module:id,title')
            ->latest('id')
            ->limit(12)
            ->get()
            ->map(fn (ModuleSubmission $s) => [
                'id' => 'lms-'.$s->id,
                'project_title' => $s->module?->title ? 'Tugas: '.$s->module->title : 'Proyek LMS',
                'project_url' => $s->submission_url,
                'category' => 'tugas_lms',
                'attachment_url' => $s->attachmentUrl(),
            ]);
        $projects = $noteProjects->concat($lmsProjects)->values();

        return response()->json([
            'data' => [
                'student' => ['id' => $student->id, 'name' => $student->name, 'student_code' => $student->student_code],
                'stats' => ['present_sessions' => $presentCount, 'active_classes' => $enrollments->count(), 'projects_count' => $projects->count()],
                'upcoming_sessions' => $upcoming,
                'classes' => $classes,
                'projects' => $projects,
            ],
        ]);
    }

    /** Student submits LMS project directly from Student Portal. */
    public function submitModule(Request $request, LearningModule $module): JsonResponse
    {
        /** @var Student $student */
        $student = $request->attributes->get('student_portal_student');
        if (! $module->is_published) {
            abort(404);
        }

        $data = $request->validate([
            'enrollment_id' => ['required', 'integer'],
            'submission_url' => ['nullable', 'url', 'max:500'],
            'student_note' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpeg,jpg,png', 'max:5120'],
        ]);

        if (empty($data['submission_url']) && ! $request->hasFile('attachment')) {
            throw ValidationException::withMessages(['submission_url' => ['Isi link proyek atau unggah file tugas.']]);
        }

        $enrollment = Enrollment::where('student_id', $student->id)
            ->where('status', 'aktif')
            ->with('classGroup')
            ->findOrFail($data['enrollment_id']);
        if ((int) $enrollment->classGroup->level_id !== (int) $module->program_level_id) {
            abort(404);
        }

        $existing = ModuleSubmission::where('learning_module_id', $module->id)->where('enrollment_id', $enrollment->id)->first();
        $wasRevision = $existing?->status === 'needs_revision';
        $path = $existing?->attachment_path;
        if ($file = $request->file('attachment')) {
            $path = $file->storeAs('lms-submissions', Str::uuid().'.'.$file->extension(), 'public');
        }

        $sub = ModuleSubmission::updateOrCreate(
            ['learning_module_id' => $module->id, 'enrollment_id' => $enrollment->id],
            [
                'student_id' => $student->id,
                'submission_url' => $data['submission_url'] ?? $existing?->submission_url,
                'attachment_path' => $path,
                'student_note' => $data['student_note'] ?? null,
                'status' => 'submitted',
            ]
        );

        // MF-45: Notify assigned trainers when a student resubmits a needs_revision task directly from /siswa.
        if ($wasRevision && $enrollment->classGroup) {
            $notifier = app(ParentNotifier::class);
            $trainers = $enrollment->classGroup->assignments()->with('trainer')->get()->pluck('trainer')->filter()->unique('id');
            foreach ($trainers as $tr) {
                try {
                    $notifier->notify(
                        $tr,
                        'lms_resubmitted',
                        'Revisi tugas LMS dikirim ulang',
                        "{$student->name} telah mengirim ulang revisi tugas modul {$module->title} dari Portal Siswa.",
                        ['submission_id' => $sub->id, 'module_id' => $module->id]
                    );
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return response()->json(['data' => ['id' => $sub->id, 'status' => $sub->status]], 201);
    }
}
