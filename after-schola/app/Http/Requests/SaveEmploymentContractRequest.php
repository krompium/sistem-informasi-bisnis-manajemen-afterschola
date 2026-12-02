<?php

namespace App\Http\Requests;

use App\Models\EmploymentContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveEmploymentContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($employee = $this->route('employee')) {
            Gate::authorize('update', $employee);
            return true;
        }

        if ($contract = $this->route('contract')) {
            Gate::authorize('update', $contract->employeeProfile);
            return true;
        }

        return false;
    }

    public function rules(): array
    {
        $contract = $this->route('contract');
        $requiresEndDate = in_array($this->input('contract_type'), ['pkwt', 'mitra_trainer'], true);

        return [
            'contract_number' => ['nullable', 'string', 'max:60', Rule::unique('employment_contracts', 'contract_number')->ignore($contract?->id)],
            'contract_type' => ['required', Rule::in(EmploymentContract::TYPES)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => [$requiresEndDate ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'base_salary' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'status' => ['required', Rule::in(EmploymentContract::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpeg,jpg,png', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'end_date.required' => 'Tanggal berakhir wajib diisi untuk kontrak PKWT atau Mitra Trainer.',
            'end_date.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai kontrak.',
        ];
    }
}
