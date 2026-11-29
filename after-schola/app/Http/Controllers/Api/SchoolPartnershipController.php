<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolPartnershipInquiry;
use App\Support\QontakWhatsAppService;
use App\Support\TurnstileVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Public B2B School Partnership inquiry form (/kemitraan-sekolah) & branch-scoped management pipeline. */
class SchoolPartnershipController extends Controller
{
    public function publicStore(Request $request, TurnstileVerifier $turnstile, QontakWhatsAppService $whatsapp): JsonResponse
    {
        $turnstile->verify($request);

        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'school_name' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:100'],
            'education_level' => ['required', 'in:sd,smp,sma,smk,yayasan'],
            'contact_name' => ['required', 'string', 'max:150'],
            'contact_role' => ['nullable', 'string', 'max:80'],
            'contact_email' => ['required', 'email', 'max:150'],
            'contact_phone' => ['required', 'string', 'max:30'],
            'partnership_type' => ['required', Rule::in(SchoolPartnershipInquiry::TYPES)],
            'estimated_students' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $inquiry = SchoolPartnershipInquiry::create([
            ...$data,
            'contact_email' => Str::lower(trim($data['contact_email'])),
            'status' => 'new',
        ]);

        $whatsapp->send(
            $inquiry->contact_phone,
            $inquiry->contact_name,
            'school_partnership_received',
            "Terima kasih {$inquiry->contact_name} ({$inquiry->school_name}), permintaan kemitraan {$inquiry->partnership_type} After Schola telah kami terima. Tim B2B kami akan segera menghubungi Anda.",
            $inquiry->branch_id,
        );

        return response()->json(['data' => $inquiry->load('branch:id,name')], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $query = SchoolPartnershipInquiry::visibleTo($request->user())
            ->with(['branch:id,name', 'handler:id,name'])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function update(Request $request, SchoolPartnershipInquiry $inquiry): JsonResponse
    {
        $actor = $request->user();
        if (! $actor->hasAllBranches() && ($inquiry->branch_id === null || ! $actor->handlesBranch($inquiry->branch_id))) {
            abort(404);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(SchoolPartnershipInquiry::STATUSES)],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $inquiry->update([
            ...$data,
            'handled_by' => $actor->id,
            'handled_at' => now(),
        ]);

        return response()->json(['data' => $inquiry->fresh()->load(['branch:id,name', 'handler:id,name'])]);
    }
}
