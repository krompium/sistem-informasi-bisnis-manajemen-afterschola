<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveJobPositionRequest;
use App\Http\Resources\JobPositionResource;
use App\Models\JobPosition;
use App\Support\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HrJobPositionController extends Controller
{
    public function index(Request $request)
    {
        $query = JobPosition::with('department:id,code,name')->withCount('employees')->orderBy('title');
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        return JobPositionResource::collection($query->get());
    }

    public function store(SaveJobPositionRequest $request)
    {
        $data = $request->validated();
        $data['code'] = ! blank($data['code'] ?? null)
            ? Str::upper(trim((string) $data['code']))
            : CodeGenerator::jobPosition($data['title']);

        $position = JobPosition::create($data);

        return (new JobPositionResource($position->load('department:id,code,name')->loadCount('employees')))->response()->setStatusCode(201);
    }

    public function update(SaveJobPositionRequest $request, JobPosition $position)
    {
        $data = $request->validated();
        if (blank($data['code'] ?? null) || ! $request->user()->hasRole('management')) {
            $data['code'] = $position->code;
        } else {
            $data['code'] = Str::upper(trim((string) $data['code']));
        }

        $position->update($data);

        return new JobPositionResource($position->load('department:id,code,name')->loadCount('employees'));
    }

    public function destroy(JobPosition $position)
    {
        if ($position->employees()->exists()) {
            throw ValidationException::withMessages([
                'position' => ['Jabatan masih digunakan oleh karyawan. Nonaktifkan saja bila tidak lagi dipakai.'],
            ]);
        }

        $position->delete();

        return response()->noContent();
    }
}
