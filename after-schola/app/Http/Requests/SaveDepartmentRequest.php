<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage employees') ?? false;
    }

    public function rules(): array
    {
        $department = $this->route('department');

        return [
            'code' => ['nullable', 'string', 'max:20', Rule::unique('departments', 'code')->ignore($department?->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
