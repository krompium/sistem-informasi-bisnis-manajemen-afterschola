<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'jenjang' => ['sometimes', 'in:SD,SMP,SMA'],
            'cluster' => ['nullable', 'string', 'max:60'],
            'age_range' => ['nullable', 'string', 'max:40'],
            'tipe' => ['sometimes', 'in:online,offline'],
            'description' => ['nullable', 'string'],
            'promo_video_url' => ['nullable', 'url', 'max:500'],
            'price' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'sessions_quota' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'duration_minutes' => ['sometimes', 'integer', 'min:30', 'max:360'],
            'tools_used' => ['nullable', 'string', 'max:200'],
            'capstone_project' => ['nullable', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
            'cover_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'syllabus_pdf' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
        ];
    }
}
