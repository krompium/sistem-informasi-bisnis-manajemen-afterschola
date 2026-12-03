<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// ORT-03: orang tua yang sudah punya akun menambah anak untuk trial. Data orang tua dari akunnya, tidak diisi ulang.
class StoreChildRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role parent dijaga middleware route
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'education_level' => ['required', 'in:sd,smp,sma'],
            'origin_school' => ['required', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date', 'before:today', 'after:1995-01-01'],
            'gender' => ['nullable', 'in:L,P'],
            'origin_class' => ['nullable', 'string', 'max:60'],
            'trial_slot_id' => ['required', 'integer', 'exists:trial_slots,id'],
            'consent' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'trial_slot_id.exists' => 'Slot trial tidak ditemukan.',
            'consent.accepted' => 'Persetujuan penggunaan data pribadi wajib dicentang.',
        ];
    }
}
