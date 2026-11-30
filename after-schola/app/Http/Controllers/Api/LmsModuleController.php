<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\LearningModule;
use App\Models\ModuleSubmission;
use App\Models\Program;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** LMS Learning Modules per Program Level: management curriculum CRUD, parent portal learning/submission, trainer grading. */
class LmsModuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = LearningModule::with(['programLevel.program:id,name,jenjang'])
            ->orderBy('program_level_id')
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($request->filled('program_level_id')) {
            $query->where('program_level_id', $request->integer('program_level_id'));
        }
        if ($request->filled('program_id')) {
            $pid = $request->integer('program_id');
            $query->whereHas('programLevel', fn ($l) => $l->where('program_id', $pid));
        }

        $programs = Program::where('is_active', true)
            ->with(['levels' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('name')
            ->get(['id', 'name', 'jenjang']);

        return response()->json([
            'data' => $query->get()->map(fn (LearningModule $m) => $this->serializeModule($m))->values(),
            'meta' => ['programs' => $programs],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'program_level_id' => ['required', 'integer', Rule::exists('program_levels', 'id')],
            'sort_order' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:3000'],
            'tools_used' => ['nullable', 'string', 'max:160'],
            'material_url' => ['nullable', 'url', 'max:500'],
            'video_url' => ['nullable', 'url', 'max:500'],
            'slide_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'starter_file' => ['nullable', 'file', 'mimes:pdf,zip,jpg,jpeg,png', 'max:10240'],
            'assignment_prompt' => ['nullable', 'string', 'max:3000'],
            'estimated_minutes' => ['sometimes', 'integer', 'min:15', 'max:600'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        if ($slide = $request->file('slide_pdf')) {
            $data['slide_pdf_path'] = $slide->storeAs('lms-materials', 'slide-'.Str::uuid().'.'.$slide->extension(), 'public');
        }
        if ($starter = $request->file('starter_file')) {
            $data['starter_file_path'] = $starter->storeAs('lms-materials', 'starter-'.Str::uuid().'.'.$starter->extension(), 'public');
        }
        unset($data['slide_pdf'], $data['starter_file']);

        $module = LearningModule::create($data);

        return response()->json(['data' => $this->serializeModule($module->load('programLevel.program:id,name,jenjang'))], 201);
    }

    public function update(Request $request, LearningModule $module): JsonResponse
    {
        $data = $request->validate([
            'sort_order' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:3000'],
            'tools_used' => ['nullable', 'string', 'max:160'],
            'material_url' => ['nullable', 'url', 'max:500'],
            'assignment_prompt' => ['nullable', 'string', 'max:3000'],
            'estimated_minutes' => ['sometimes', 'integer', 'min:15', 'max:600'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $module->update($data);

        return response()->json(['data' => $this->serializeModule($module->fresh()->load('programLevel.program:id,name,jenjang'))]);
    }

    public function destroy(LearningModule $module)
    {
        $module->delete();

        return response()->noContent();
    }

    /** Parent Portal (/portal/materi): published LMS modules & submissions for all active children. */
    public function parentOverview(Request $request): JsonResponse
    {
        $enrollments = Enrollment::where('status', 'aktif')
            ->whereHas('student', fn ($q) => $q->where('parent_id', $request->user()->id))
            ->with(['student:id,name', 'classGroup.program:id,name', 'classGroup.level:id,name', 'classGroup.branch:id,name'])
            ->get();

        $levelIds = $enrollments->pluck('classGroup.level_id')->filter()->unique()->values();
        $modulesByLevel = LearningModule::whereIn('program_level_id', $levelIds)
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('program_level_id');

        $subsByKey = ModuleSubmission::whereIn('enrollment_id', $enrollments->pluck('id'))
            ->with('reviewer:id,name')
            ->get()
            ->keyBy(fn (ModuleSubmission $s) => $s->enrollment_id.':'.$s->learning_module_id);

        $payload = $enrollments->map(function (Enrollment $e) use ($modulesByLevel, $subsByKey) {
            $modules = ($modulesByLevel->get($e->classGroup->level_id) ?? collect())->map(function (LearningModule $m) use ($e, $subsByKey) {
                $sub = $subsByKey->get($e->id.':'.$m->id);

                return [
                    'id' => $m->id,
                    'sort_order' => $m->sort_order,
                    'title' => $m->title,
                    'summary' => $m->summary,
                    'tools_used' => $m->tools_used,
                    'material_url' => $m->material_url,
                    'video_url' => $m->video_url,
                    'slide_pdf_url' => $m->slide_pdf_path ? Storage::disk('public')->url($m->slide_pdf_path) : null,
                    'starter_file_url' => $m->starter_file_path ? Storage::disk('public')->url($m->starter_file_path) : null,
                    'assignment_prompt' => $m->assignment_prompt,
                    'estimated_minutes' => $m->estimated_minutes,
                    'submission' => $sub ? [
                        'id' => $sub->id,
                        'submission_url' => $sub->submission_url,
                        'attachment_url' => $sub->attachmentUrl(),
                        'student_note' => $sub->student_note,
                        'status' => $sub->status,
                        'score' => $sub->score,
                        'trainer_feedback' => $sub->trainer_feedback,
                        'reviewed_by' => $sub->reviewer?->name,
                        'reviewed_at' => $sub->reviewed_at?->toISOString(),
                    ] : null,
                ];
            })->values();

            return [
                'enrollment_id' => $e->id,
                'student_id' => $e->student_id,
                'student_name' => $e->student?->name,
                'class_name' => $e->classGroup?->name,
                'program_name' => $e->classGroup?->program?->name,
                'level_name' => $e->classGroup?->level?->name,
                'branch_name' => $e->classGroup?->branch?->name,
                'modules' => $modules,
            ];
        })->values();

        return response()->json(['data' => $payload]);
    }

    /** Parent submits or updates a project/exercise for their child on a published module. */
    public function submitByParent(Request $request, LearningModule $module): JsonResponse
    {
        if (! $module->is_published) {
            abort(404);
        }

        $data = $request->validate([
            'enrollment_id' => ['required', 'integer', Rule::exists('enrollments', 'id')],
            'submission_url' => ['nullable', 'url', 'max:500'],
            'student_note' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpeg,jpg,png', 'max:5120'],
        ]);

        if (empty($data['submission_url']) && ! $request->hasFile('attachment')) {
            throw ValidationException::withMessages(['submission_url' => ['Isi tautan karya/proyek atau unggah file tugas.']]);
        }

        $enrollment = Enrollment::where('status', 'aktif')
            ->whereHas('student', fn ($q) => $q->where('parent_id', $request->user()->id))
            ->with('classGroup')
            ->findOrFail($data['enrollment_id']);

        if ((int) $enrollment->classGroup->level_id !== (int) $module->program_level_id) {
            abort(404);
        }

        $existing = ModuleSubmission::where('learning_module_id', $module->id)->where('enrollment_id', $enrollment->id)->first();
        $path = $existing?->attachment_path;
        if ($file = $request->file('attachment')) {
            $path = $file->storeAs('lms-submissions', Str::uuid().'.'.$file->extension(), 'public');
        }

        $sub = ModuleSubmission::updateOrCreate(
            ['learning_module_id' => $module->id, 'enrollment_id' => $enrollment->id],
            [
                'student_id' => $enrollment->student_id,
                'submission_url' => $data['submission_url'] ?? $existing?->submission_url,
                'attachment_path' => $path,
                'student_note' => $data['student_note'] ?? null,
                'status' => 'submitted',
            ]
        );

        return response()->json(['data' => [
            'id' => $sub->id,
            'learning_module_id' => $sub->learning_module_id,
            'enrollment_id' => $sub->enrollment_id,
            'submission_url' => $sub->submission_url,
            'attachment_url' => $sub->attachmentUrl(),
            'student_note' => $sub->student_note,
            'status' => $sub->status,
        ]], 201);
    }

    /** Trainer & Management queue of student module submissions (scoped by class assignment / branch). */
    public function submissions(Request $request): JsonResponse
    {
        $subs = ModuleSubmission::visibleToStaff($request->user())
            ->with(['module:id,title,sort_order', 'student:id,name', 'enrollment.classGroup:id,name,branch_id', 'reviewer:id,name'])
            ->orderByRaw("CASE status WHEN 'submitted' THEN 0 WHEN 'needs_revision' THEN 1 ELSE 2 END")
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (ModuleSubmission $s) => [
                'id' => $s->id,
                'module_title' => $s->module?->title,
                'student_name' => $s->student?->name,
                'class_name' => $s->enrollment?->classGroup?->name,
                'submission_url' => $s->submission_url,
                'attachment_url' => $s->attachmentUrl(),
                'student_note' => $s->student_note,
                'status' => $s->status,
                'score' => $s->score,
                'trainer_feedback' => $s->trainer_feedback,
                'reviewed_by' => $s->reviewer?->name,
                'updated_at' => $s->updated_at?->toISOString(),
            ])->values();

        return response()->json(['data' => $subs]);
    }

    public function reviewSubmission(Request $request, ModuleSubmission $submission): JsonResponse
    {
        if (! ModuleSubmission::visibleToStaff($request->user())->whereKey($submission->id)->exists()) {
            abort(404);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(['reviewed', 'needs_revision'])],
            'score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'trainer_feedback' => ['required', 'string', 'max:2000'],
        ]);

        $submission->update([
            ...$data,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json(['data' => $submission->fresh()]);
    }

    /** @return array<string, mixed> */
    private function serializeModule(LearningModule $m): array
    {
        return [
            'id' => $m->id,
            'program_level_id' => $m->program_level_id,
            'level_name' => $m->programLevel?->name,
            'program_id' => $m->programLevel?->program?->id,
            'program_name' => $m->programLevel?->program?->name,
            'sort_order' => $m->sort_order,
            'title' => $m->title,
            'summary' => $m->summary,
            'tools_used' => $m->tools_used,
            'material_url' => $m->material_url,
            'video_url' => $m->video_url,
            'slide_pdf_url' => $m->slide_pdf_path ? Storage::disk('public')->url($m->slide_pdf_path) : null,
            'starter_file_url' => $m->starter_file_path ? Storage::disk('public')->url($m->starter_file_path) : null,
            'assignment_prompt' => $m->assignment_prompt,
            'estimated_minutes' => $m->estimated_minutes,
            'is_published' => (bool) $m->is_published,
        ];
    }
}
