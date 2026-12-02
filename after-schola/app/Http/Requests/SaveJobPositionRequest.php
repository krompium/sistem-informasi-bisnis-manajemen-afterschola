<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveJobPositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage employees') ?? false;
    }

    public function rules(): array
    {
        $position = $this->route('position');

        return [
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('job_positions', 'code')->ignore($position?->id)],
            'title' => ['required', 'string', 'max:120'],
            'level' => ['nullable', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
