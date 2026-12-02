<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'parent_name' => is_string($this->input('parent_name')) ? trim($this->input('parent_name')) : $this->input('parent_name'),
            'parent_email' => is_string($this->input('parent_email')) ? Str::lower(trim($this->input('parent_email'))) : $this->input('parent_email'),
            'parent_phone' => is_string($this->input('parent_phone')) ? trim($this->input('parent_phone')) : $this->input('parent_phone'),
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'origin_school' => is_string($this->input('origin_school')) ? trim($this->input('origin_school')) : $this->input('origin_school'),
        ]);
    }

    public function rules(): array
    {
        return [
            'parent_name' => ['required', 'string', 'max:255'],
            'parent_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'parent_phone' => ['required', 'regex:/^[0-9+\-\s()]{8,20}$/'],
            'name' => ['required', 'string', 'max:255'],
            'education_level' => ['required', 'in:sd,smp,sma'],
            'origin_school' => ['required', 'string', 'max:255'],
            'origin_class' => ['nullable', 'string', 'max:60'],
            'trial_slot_id' => ['required', 'integer', 'exists:trial_slots,id'],
            'consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'parent_email.unique' => 'Email sudah terdaftar. Silakan masuk untuk menambah data anak.',
            'parent_phone.regex' => 'Nomor telepon tidak valid.',
            'trial_slot_id.exists' => 'Slot trial tidak ditemukan.',
            'consent.accepted' => 'Persetujuan penggunaan data pribadi wajib dicentang.',
        ];
    }
}
