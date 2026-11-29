<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveDepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use Illuminate\Validation\ValidationException;

class HrDepartmentController extends Controller
{
    public function index()
    {
        return DepartmentResource::collection(
            Department::withCount(['positions', 'employees'])->orderBy('name')->get()
        );
    }

    public function store(SaveDepartmentRequest $request)
    {
        $department = Department::create($request->validated());

        return (new DepartmentResource($department->loadCount(['positions', 'employees'])))->response()->setStatusCode(201);
    }

    public function update(SaveDepartmentRequest $request, Department $department)
    {
        $department->update($request->validated());

        return new DepartmentResource($department->loadCount(['positions', 'employees']));
    }

    public function destroy(Department $department)
    {
        if ($department->positions()->exists() || $department->employees()->exists()) {
            throw ValidationException::withMessages([
                'department' => ['Departemen masih digunakan oleh jabatan atau karyawan. Nonaktifkan saja bila tidak lagi dipakai.'],
            ]);
        }

        $department->delete();

        return response()->noContent();
    }
}
