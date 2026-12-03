<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveEmploymentContractRequest;
use App\Http\Resources\EmployeeDocumentResource;
use App\Http\Resources\EmploymentContractResource;
use App\Models\EmployeeDocument;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Support\CodeGenerator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Contracts and private HR documents (stored on local disk, served via authenticated download). */
class HrContractDocumentController extends Controller
{
    public function expiringContracts(Request $request)
    {
        $days = min(max($request->integer('days', 30), 1), 180);

        $contracts = EmploymentContract::visibleTo($request->user())
            ->expiringWithin($days)
            ->with(['employeeProfile.user:id,name', 'employeeProfile.branch:id,name', 'employeeProfile.department:id,name', 'employeeProfile.jobPosition:id,title'])
            ->orderBy('end_date')
            ->get();

        return EmploymentContractResource::collection($contracts);
    }

    public function storeContract(SaveEmploymentContractRequest $request, EmployeeProfile $employee)
    {
        $data = $request->validated();
        $path = null;
        if ($file = $request->file('document')) {
            $path = $file->storeAs('hr-contracts', Str::uuid().'.'.$file->extension(), 'local');
        }

        $contract = DB::transaction(function () use ($employee, $data, $path, $request) {
            if ($data['status'] === 'active' && $data['contract_type'] !== 'addendum') {
                $employee->contracts()->where('status', 'active')->where('contract_type', '!=', 'addendum')->update(['status' => 'expired']);
            }

            $created = $employee->contracts()->create([
                'contract_number' => ! blank($data['contract_number'] ?? null) ? Str::upper(trim((string) $data['contract_number'])) : CodeGenerator::contract($data['contract_type'], $employee->branch_id),
                'contract_type' => $data['contract_type'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'base_salary' => $data['base_salary'],
                'status' => $data['status'],
                'document_path' => $path,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            if ($data['status'] === 'active' && $request->boolean('sync_salary', true) && (float) $data['base_salary'] > 0) {
                $this->syncSalaryFromContract($employee, (float) $data['base_salary'], $data['start_date']);
            }

            return $created;
        });

        return (new EmploymentContractResource($contract->load('creator:id,name')))->response()->setStatusCode(201);
    }

    public function updateContract(SaveEmploymentContractRequest $request, EmploymentContract $contract)
    {
        $data = $request->validated();
        $newPath = $contract->document_path;
        if ($file = $request->file('document')) {
            if ($contract->document_path && Storage::disk('local')->exists($contract->document_path)) {
                Storage::disk('local')->delete($contract->document_path);
            }
            $newPath = $file->storeAs('hr-contracts', Str::uuid().'.'.$file->extension(), 'local');
        }

        DB::transaction(function () use ($contract, $data, $newPath, $request) {
            if ($data['status'] === 'active' && $data['contract_type'] !== 'addendum') {
                $contract->employeeProfile->contracts()
                    ->whereKeyNot($contract->id)
                    ->where('status', 'active')
                    ->where('contract_type', '!=', 'addendum')
                    ->update(['status' => 'expired']);
            }

            $contractNumber = (! blank($data['contract_number'] ?? null) && $request->user()->hasRole('management'))
                ? Str::upper(trim((string) $data['contract_number']))
                : $contract->contract_number;

            $contract->update([
                'contract_number' => $contractNumber,
                'contract_type' => $data['contract_type'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'base_salary' => $data['base_salary'],
                'status' => $data['status'],
                'document_path' => $newPath,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($data['status'] === 'active' && $request->boolean('sync_salary', true) && (float) $data['base_salary'] > 0) {
                $this->syncSalaryFromContract($contract->employeeProfile, (float) $data['base_salary'], $data['start_date']);
            }
        });

        return new EmploymentContractResource($contract->fresh()->load('creator:id,name'));
    }

    public function downloadContract(EmploymentContract $contract)
    {
        $this->authorize('view', $contract->employeeProfile);

        if (! $contract->document_path || ! Storage::disk('local')->exists($contract->document_path)) {
            abort(404);
        }

        $ext = pathinfo($contract->document_path, PATHINFO_EXTENSION) ?: 'pdf';
        return Storage::disk('local')->download($contract->document_path, Str::slug($contract->contract_number).'.'.$ext);
    }

    public function storeDocument(Request $request, EmployeeProfile $employee)
    {
        $this->authorize('update', $employee);

        $data = $request->validate([
            'category' => ['required', Rule::in(EmployeeDocument::CATEGORIES)],
            'title' => ['required', 'string', 'max:150'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
            'file' => ['required', 'file', 'mimes:pdf,jpeg,jpg,png', 'max:5120'],
        ]);

        $file = $request->file('file');
        $path = $file->storeAs('hr-documents', Str::uuid().'.'.$file->extension(), 'local');

        $doc = $employee->documents()->create([
            'category' => $data['category'],
            'title' => $data['title'],
            'file_path' => $path,
            'expires_at' => $data['expires_at'] ?? null,
            'uploaded_by' => $request->user()->id,
        ]);

        return (new EmployeeDocumentResource($doc->load('uploader:id,name')))->response()->setStatusCode(201);
    }

    public function downloadDocument(EmployeeDocument $document)
    {
        $this->authorize('view', $document->employeeProfile);

        if (! $document->file_path || ! Storage::disk('local')->exists($document->file_path)) {
            abort(404);
        }

        $ext = pathinfo($document->file_path, PATHINFO_EXTENSION) ?: 'pdf';
        return Storage::disk('local')->download($document->file_path, Str::slug($document->title).'.'.$ext);
    }

    public function destroyDocument(EmployeeDocument $document)
    {
        $this->authorize('update', $document->employeeProfile);

        if ($document->file_path && Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }
        $document->delete();

        return response()->noContent();
    }

    private function syncSalaryFromContract(EmployeeProfile $employee, float $baseSalary, string $effectiveDate): void
    {
        \App\Models\SalaryStructure::updateOrCreate(
            ['employee_profile_id' => $employee->id],
            [
                'base_salary' => $baseSalary,
                'effective_date' => $effectiveDate,
                'bpjs_kesehatan_enrolled' => $employee->employment_type !== 'mitra_trainer',
                'bpjs_tk_enrolled' => $employee->employment_type !== 'mitra_trainer',
            ]
        );
    }
}
