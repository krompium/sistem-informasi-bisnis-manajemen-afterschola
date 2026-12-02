<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ReferenceSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Public & authenticated catalog search + inline school addition for SchoolCombobox.vue. */
class ReferenceSchoolController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'education_level' => ['nullable', Rule::in(ReferenceSchool::LEVELS)],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ReferenceSchool::query()->orderByDesc('is_verified')->orderBy('name');

        if (! empty($data['education_level'])) {
            $query->where('education_level', $data['education_level']);
        }
        if (! empty($data['q'])) {
            $like = '%'.trim((string) $data['q']).'%';
            $query->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('district', 'like', $like)
                    ->orWhere('city', 'like', $like);
            });
        }

        $items = $query->limit($data['limit'] ?? 30)->get([
            'id', 'name', 'education_level', 'city', 'district', 'is_verified',
        ]);

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'education_level' => ['required', Rule::in(ReferenceSchool::LEVELS)],
            'city' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
        ]);

        $cleanName = preg_replace('/\s+/', ' ', trim($data['name'])) ?? trim($data['name']);
        $normalized = ReferenceSchool::normalizeName($cleanName);

        $existing = ReferenceSchool::where('education_level', $data['education_level'])
            ->where('normalized_name', $normalized)
            ->first();

        if ($existing) {
            return response()->json([
                'data' => $existing->only(['id', 'name', 'education_level', 'city', 'district', 'is_verified']),
                'created' => false,
            ], 200);
        }

        $school = ReferenceSchool::create([
            'name' => $cleanName,
            'normalized_name' => $normalized,
            'education_level' => $data['education_level'],
            'city' => trim((string) ($data['city'] ?? '')) ?: 'Kota Bandung',
            'district' => trim((string) ($data['district'] ?? '')) ?: null,
            'is_verified' => false,
            'created_by' => $request->user()?->id,
        ]);

        return response()->json([
            'data' => $school->only(['id', 'name', 'education_level', 'city', 'district', 'is_verified']),
            'created' => true,
        ], 201);
    }
}
