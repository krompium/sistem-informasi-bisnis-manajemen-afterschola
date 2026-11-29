<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveProgressNoteRequest;
use App\Http\Resources\ProgressNoteResource;
use App\Models\ProgressNote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Catatan progres (Modul 8, TRN-08/MGT-44). Baca: trainer dan Management, dibatasi query (ProgressNote::visibleTo).
 * Tulis: role trainer di route; penulis diambil dari login, bukan dari body.
 */
class ProgressNoteController extends Controller
{
    private const WITH = ['student:id,name', 'classSession:id,class_group_id,date,meeting_no', 'trainer:id,name'];

    public function index(Request $request)
    {
        $query = ProgressNote::visibleTo($request->user())->with(self::WITH)->latest('id');

        foreach (['student_id', 'class_session_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->integer($filter));
            }
        }
        if ($request->filled('class_group_id')) {
            $query->whereHas('classSession', fn ($s) => $s->where('class_group_id', $request->integer('class_group_id')));
        }

        return ProgressNoteResource::collection($query->paginate(min($request->integer('per_page', 25), 100)));
    }

    public function store(SaveProgressNoteRequest $request)
    {
        $extra = $this->validatePortfolio($request);
        $note = ProgressNote::create($request->validated() + $extra + ['trainer_id' => $request->user()->id]);

        return (new ProgressNoteResource($note->load(self::WITH)))
            ->additional(['portfolio' => $this->portfolioMeta($note)])
            ->response()->setStatusCode(201);
    }

    public function update(SaveProgressNoteRequest $request, ProgressNote $progressNote)
    {
        $extra = $this->validatePortfolio($request, $progressNote->attachment_path);
        $progressNote->update($request->validated() + $extra);

        return (new ProgressNoteResource($progressNote->fresh()->load(self::WITH)))
            ->additional(['portfolio' => $this->portfolioMeta($progressNote->fresh())]);
    }

    private function validatePortfolio(Request $request, ?string $existingPath = null): array
    {
        $data = $request->validate([
            'project_title' => ['nullable', 'string', 'max:160'],
            'project_url' => ['nullable', 'url', 'max:500'],
            'portfolio_category' => ['nullable', Rule::in(ProgressNote::PORTFOLIO_CATEGORIES)],
            'is_featured_portfolio' => ['sometimes', 'boolean'],
            'attachment' => ['nullable', 'image', 'mimes:jpeg,jpg,png', 'max:5120'],
        ]);

        $path = $existingPath;
        if ($file = $request->file('attachment')) {
            $path = $file->storeAs('progress-projects', Str::uuid().'.'.$file->extension(), 'public');
        }
        unset($data['attachment']);
        if ($path !== $existingPath) {
            $data['attachment_path'] = $path;
        }
        // B-09 fix: Trainers cannot self-publish children's photos to public /karya without Management curation.
        if (! $request->user()?->canAny(['manage programs', 'review reports'])) {
            $data['is_featured_portfolio'] = false;
        }

        return $data;
    }

    private function portfolioMeta(ProgressNote $note): array
    {
        return [
            'project_title' => $note->project_title,
            'project_url' => $note->project_url,
            'portfolio_category' => $note->portfolio_category,
            'is_featured_portfolio' => (bool) $note->is_featured_portfolio,
            'attachment_url' => $note->attachment_path ? Storage::disk('public')->url($note->attachment_path) : null,
        ];
    }
}
