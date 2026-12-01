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

        // When created from UI with auto_setup_defaults=true, immediately seed starter levels & rubric criteria
        // so the brand-new program works end-to-end in Trial Slots, Classes, LMS, and Report Evaluations.
        if ($request->boolean('auto_setup_defaults')) {
            $program->levels()->createMany([
                ['name' => 'Beginner', 'sort_order' => 1],
                ['name' => 'Intermediate', 'sort_order' => 2],
            ]);
            $program->rubricCriteria()->createMany([
                ['name' => 'Logika & Pemahaman Konsep', 'max_score' => 100],
                ['name' => 'Kreativitas & Kualitas Karya', 'max_score' => 100],
                ['name' => 'Sikap Belajar & Kolaborasi', 'max_score' => 100],
            ]);
        }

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
