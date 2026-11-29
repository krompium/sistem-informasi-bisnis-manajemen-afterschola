<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Program;
use App\Models\TrialWaitlist;
use App\Support\QontakWhatsAppService;
use App\Support\TurnstileVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Public waitlist signup when trial slots are full + branch-scoped management queue. */
class TrialWaitlistController extends Controller
{
    public function publicStore(Request $request, QontakWhatsAppService $whatsapp, TurnstileVerifier $turnstile): JsonResponse
    {
        $turnstile->verify($request);
        $data = $request->validate([
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'trial_slot_id' => ['nullable', 'integer', Rule::exists('trial_slots', 'id')],
            'child_name' => ['required', 'string', 'max:150'],
            'education_level' => ['required', 'in:sd,smp,sma'],
            'origin_school' => ['required', 'string', 'max:150'],
            'parent_name' => ['required', 'string', 'max:150'],
            'parent_email' => ['required', 'email', 'max:150'],
            'parent_phone' => ['required', 'string', 'max:30'],
            'preferred_schedule' => ['nullable', 'string', 'max:160'],
        ]);

        $waitlist = TrialWaitlist::create([
            ...$data,
            'parent_email' => Str::lower(trim($data['parent_email'])),
            'status' => 'waiting',
        ]);

        $program = Program::find($waitlist->program_id);
        $whatsapp->send(
            $waitlist->parent_phone,
            $waitlist->parent_name,
            'trial_waitlist_joined',
            "Halo {$waitlist->parent_name}, {$waitlist->child_name} telah masuk daftar tunggu (waitlist) untuk program " . ($program?->name ?? 'After Schola') . '. Tim kami akan menghubungi Anda segera saat kursi dibuka.',
            $waitlist->branch_id,
        );

        return response()->json(['data' => $waitlist->load(['program:id,name', 'branch:id,name'])], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $query = TrialWaitlist::visibleTo($request->user())
            ->with(['program:id,name', 'branch:id,name'])
            ->orderByRaw("CASE status WHEN 'waiting' THEN 0 WHEN 'contacted' THEN 1 ELSE 2 END")
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        return response()->json(['data' => $query->limit(100)->get()]);
    }

    public function update(Request $request, TrialWaitlist $waitlist): JsonResponse
    {
        if ($waitlist->branch_id !== null && ! $request->user()->handlesBranch($waitlist->branch_id)) {
            abort(404);
        }
        if ($waitlist->branch_id === null && ! $request->user()->hasAllBranches()) {
            abort(404);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(TrialWaitlist::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $waitlist->update([
            ...$data,
            'notified_at' => $data['status'] === 'contacted' ? now() : $waitlist->notified_at,
        ]);

        return response()->json(['data' => $waitlist->fresh()->load(['program:id,name', 'branch:id,name'])]);
    }
}
