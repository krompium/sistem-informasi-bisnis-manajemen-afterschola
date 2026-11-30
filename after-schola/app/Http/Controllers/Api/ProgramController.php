<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProgramRequest;
use App\Http\Requests\UpdateProgramRequest;
use App\Http\Resources\ProgramResource;
use App\Models\Program;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProgramController extends Controller
{
    public function index()
    {
        return ProgramResource::collection(Program::with(['levels', 'rubricCriteria'])->latest()->get());
    }

    public function store(StoreProgramRequest $request)
    {
        $data = $request->validated();
        if ($cover = $request->file('cover_image')) {
            $data['cover_image_path'] = $cover->storeAs('program-assets', 'cover-'.Str::uuid().'.'.$cover->extension(), 'public');
        }
        if ($pdf = $request->file('syllabus_pdf')) {
            $data['syllabus_pdf_path'] = $pdf->storeAs('program-assets', 'syllabus-'.Str::uuid().'.'.$pdf->extension(), 'public');
        }
        unset($data['cover_image'], $data['syllabus_pdf']);

        $program = Program::create($data);

        return (new ProgramResource($program->load(['levels', 'rubricCriteria'])))->response()->setStatusCode(201);
    }

    public function show(Program $program)
    {
        return new ProgramResource($program->load(['levels', 'rubricCriteria']));
    }

    public function update(UpdateProgramRequest $request, Program $program)
    {
        $data = $request->validated();
        if ($cover = $request->file('cover_image')) {
            if ($program->cover_image_path && Storage::disk('public')->exists($program->cover_image_path)) {
                Storage::disk('public')->delete($program->cover_image_path);
            }
            $data['cover_image_path'] = $cover->storeAs('program-assets', 'cover-'.Str::uuid().'.'.$cover->extension(), 'public');
        }
        if ($pdf = $request->file('syllabus_pdf')) {
            if ($program->syllabus_pdf_path && Storage::disk('public')->exists($program->syllabus_pdf_path)) {
                Storage::disk('public')->delete($program->syllabus_pdf_path);
            }
            $data['syllabus_pdf_path'] = $pdf->storeAs('program-assets', 'syllabus-'.Str::uuid().'.'.$pdf->extension(), 'public');
        }
        unset($data['cover_image'], $data['syllabus_pdf']);

        $program->update($data);

        return new ProgramResource($program->fresh()->load(['levels', 'rubricCriteria']));
    }

    public function destroy(Program $program)
    {
        if ($program->isInUse()) {
            throw ValidationException::withMessages([
                'program' => ['Program sudah dipakai, nonaktifkan saja.'],
            ]);
        }

        $program->delete();

        return response()->noContent();
    }

    public function publicIndex()
    {
        return ProgramResource::collection(
            Program::where('is_active', true)->with(['levels'])->latest()->get()
        );
    }

    public function publicShow(Program $program)
    {
        abort_unless($program->is_active, 404);

        return new ProgramResource($program->load(['levels']));
    }
}
