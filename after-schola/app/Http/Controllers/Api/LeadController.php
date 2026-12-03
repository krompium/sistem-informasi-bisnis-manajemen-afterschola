<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLeadRequest;
use App\Http\Requests\UpdateLeadRequest;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Models\TrialSlot;
use App\Models\User;
use App\Notifications\TrialRegisteredNotification;
use App\Support\QontakWhatsAppService;
use App\Support\TurnstileVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'program_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(Lead::STATUS_LABELS))],
        ]);

        $leads = Lead::visibleTo($request->user())->filter($filters)
            ->with(['parent:id,name,email,phone', 'branch:id,name', 'program:id,name', 'trialSlot.program:id,name', 'trialSlot.branch:id,name', 'trialSlot.trainer:id,name'])
            ->latest('id')
            ->paginate(25);

        return LeadResource::collection($leads);
    }

    public function update(UpdateLeadRequest $request, Lead $lead)
    {
        $lead->update($request->validated());

        return new LeadResource($lead->load(['parent:id,name,email,phone', 'branch:id,name', 'program:id,name', 'trialSlot.program:id,name', 'trialSlot.branch:id,name', 'trialSlot.trainer:id,name']));
    }

    public function store(StoreLeadRequest $request, TurnstileVerifier $turnstile)
    {
        $turnstile->verify($request);
        $data = $request->validated();
        $email = Str::lower(trim($data['parent_email']));
        $normName = mb_strtolower(trim($data['name']));

        // DEF-02: Idempotent guard against duplicate retry submissions within 10 minutes.
        $existingDup = Lead::whereRaw('LOWER(TRIM(parent_email)) = ?', [$email])
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normName])
            ->where('trial_slot_id', (int) $data['trial_slot_id'])
            ->where('created_at', '>=', now()->subMinutes(10))
            ->first();

        if ($existingDup) {
            return (new LeadResource($existingDup->load('trialSlot.program', 'trialSlot.branch', 'trialSlot.trainer')))
                ->response()->setStatusCode(200);
        }

        // M-34: Strict education-level compatibility guard (SD cannot pick SMP/SMA).
        $slotCheck = TrialSlot::with('program:id,name,jenjang')->find((int) $data['trial_slot_id']);
        if ($slotCheck?->program && ! $slotCheck->program->matchesEducationLevel($data['education_level'])) {
            throw ValidationException::withMessages([
                'trial_slot_id' => ["Program {$slotCheck->program->name} khusus jenjang {$slotCheck->program->jenjang}, tidak sesuai dengan jenjang ".strtoupper($data['education_level']).'.'],
            ]);
        }

        [$lead, $parent] = DB::transaction(function () use ($data, $email) {
            $slot = TrialSlot::lockBookable((int) $data['trial_slot_id']);

            $parent = User::create([
                'name' => $data['parent_name'],
                'email' => $email,
                'phone' => $data['parent_phone'],
                'pdp_consented_at' => now(),
                'password' => Str::random(40),
                'has_password' => false,
                'is_active' => true,
            ]);
            $parent->assignRole('parent');

            $lead = Lead::create([
                'name' => trim($data['name']),
                'birth_date' => $data['birth_date'] ?? null,
                'gender' => $data['gender'] ?? null,
                'education_level' => $data['education_level'],
                'origin_class' => ! empty($data['origin_class']) ? trim((string) $data['origin_class']) : null,
                'origin_school' => trim($data['origin_school']),
                'parent_email' => $email,
                'parent_id' => $parent->id,
                'branch_id' => $slot->branch_id,
                'program_id' => $slot->program_id,
                'trial_slot_id' => $slot->id,
                'status' => 'trial_scheduled',
                'note' => ! empty($data['origin_class']) ? 'Kelas: '.trim((string) $data['origin_class']) : null,
                'consented_at' => now(),
            ]);

            return [$lead, $parent];
        });

        $this->sendConfirmation($lead, $parent);

        return (new LeadResource($lead->load('trialSlot.program', 'trialSlot.branch', 'trialSlot.trainer')))
            ->response()->setStatusCode(201);
    }

    private function sendConfirmation(Lead $lead, User $parent): void
    {
        try {
            $parent->notify(new TrialRegisteredNotification($lead, Password::createToken($parent)));
        } catch (\Throwable $e) {
            Log::error('Failed to send trial confirmation email.', ['lead_id' => $lead->id, 'error' => $e->getMessage()]);
        }

        try {
            if ($parent->phone) {
                $lead->loadMissing('trialSlot.program', 'trialSlot.branch', 'trialSlot.trainer');
                $prog = $lead->trialSlot?->program?->name ?? 'After Schola';
                $branch = $lead->trialSlot?->branch?->name ?? 'Cabang';
                $trainer = $lead->trialSlot?->trainer?->name ? ' bersama '.$lead->trialSlot->trainer->name : '';
                $time = $lead->trialSlot?->starts_at?->copy()->setTimezone(config('app.display_timezone'))->format('d/m/Y H:i') ?? '';
                app(QontakWhatsAppService::class)->send(
                    $parent->phone,
                    $parent->name,
                    'trial_registered',
                    "Halo {$parent->name}, pendaftaran trial {$lead->name} untuk program {$prog} ({$branch}{$trainer}) pada {$time} WIB berhasil tercatat.",
                    $lead->branch_id,
                    $parent,
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to send trial confirmation WhatsApp.', ['lead_id' => $lead->id, 'error' => $e->getMessage()]);
        }
    }
}
