<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'jenjang' => ['required', 'in:SD,SMP,SMA'],
            'tipe' => ['required', 'in:online,offline'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'sessions_quota' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'is_active' => ['boolean'],
        ];
    }
}