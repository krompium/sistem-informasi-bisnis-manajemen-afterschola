<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChildRequest;
use App\Http\Resources\ParentChildResource;
use App\Models\Lead;
use App\Models\TrialSlot;
use App\Notifications\TrialRegisteredNotification;
use App\Support\EnrollmentFlow;
use App\Support\OperationalPolicy;
use App\Support\QontakWhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Portal Orang Tua (ORT-02..05 + Patch 19/22 configurable Trial Reschedule). */
class ParentChildController extends Controller
{
    private const WITH = [
        'program:id,name,price', 'branch:id,name', 'trialSlot:id,starts_at',
        'trialEvaluation.level', 'trialEvaluation.decision.registration.activeInvoice', 'trialEvaluation.decision.registration.student.enrollments',
        'latestRegistration.activeInvoice', 'latestRegistration.student.enrollments',
    ];

    public function __construct(private EnrollmentFlow $flow) {}

    public function index(Request $request)
    {
        return ParentChildResource::collection(
            Lead::where('parent_id', $request->user()->id)->with(self::WITH)->latest('id')->get()
        );
    }

    public function show(Request $request, int $child)
    {
        return new ParentChildResource($this->ownChild($request, $child));
    }

    public function store(StoreChildRequest $request)
    {
        $data = $request->validated();
        $parent = $request->user();

        $lead = DB::transaction(function () use ($data, $parent) {
            $slot = TrialSlot::lockBookable((int) $data['trial_slot_id']);

            return Lead::create([
                'name' => $data['name'],
                'education_level' => $data['education_level'],
                'origin_school' => $data['origin_school'],
                'parent_email' => $parent->email,
                'parent_id' => $parent->id,
                'branch_id' => $slot->branch_id,
                'program_id' => $slot->program_id,
                'trial_slot_id' => $slot->id,
                'status' => 'trial_scheduled',
                'note' => ! empty($data['origin_class']) ? 'Kelas: '.trim((string) $data['origin_class']) : null,
                'consented_at' => now(),
            ]);
        });

        try {
            $parent->notify(new TrialRegisteredNotification($lead));
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim konfirmasi pendaftaran trial.', ['lead_id' => $lead->id, 'error' => $e->getMessage()]);
        }

        return (new ParentChildResource($this->ownChild($request, $lead->id)))->response()->setStatusCode(201);
    }

    public function decision(Request $request, int $child)
    {
        $lead = $this->ownChild($request, $child);

        $data = $request->validate([
            'decision' => ['required', 'in:lanjut,tidak'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $lead->trialEvaluation) {
            throw ValidationException::withMessages(['decision' => ['Trial belum dievaluasi, keputusan belum dapat dibuat.']]);
        }

        $this->flow->decide($lead->trialEvaluation, $data, $request->user());

        return new ParentChildResource($this->ownChild($request, $child));
    }

    /** Reschedule child trial to another open slot (configurable limit, releases old seat & clears no-show evaluation). */
    public function reschedule(Request $request, int $child)
    {
        $lead = $this->ownChild($request, $child);
        $data = $request->validate([
            'trial_slot_id' => ['required', 'integer', 'exists:trial_slots,id'],
        ]);

        $maxReschedules = OperationalPolicy::maxTrialReschedules();
        if ($lead->reschedule_count >= $maxReschedules) {
            throw ValidationException::withMessages(['trial_slot_id' => ['Batas penjadwalan ulang trial (maks. '.$maxReschedules.' kali) telah tercapai. Hubungi admin cabang.']]);
        }
        if ((int) $data['trial_slot_id'] === (int) $lead->trial_slot_id) {
            throw ValidationException::withMessages(['trial_slot_id' => ['Pilih slot jadwal trial yang berbeda dari jadwal saat ini.']]);
        }
        if ($lead->trialEvaluation && $lead->trialEvaluation->attendance === 'hadir') {
            throw ValidationException::withMessages(['trial_slot_id' => ['Anak sudah menghadiri dan dievaluasi pada sesi trial sehingga tidak perlu dijadwalkan ulang.']]);
        }

        DB::transaction(function () use ($lead, $data) {
            $slot = TrialSlot::lockBookable((int) $data['trial_slot_id']);
            if ($lead->trialEvaluation && $lead->trialEvaluation->attendance !== 'hadir') {
                $lead->trialEvaluation->delete();
            }
            $lead->update([
                'trial_slot_id' => $slot->id,
                'branch_id' => $slot->branch_id,
                'program_id' => $slot->program_id,
                'status' => 'trial_scheduled',
                'reschedule_count' => (int) $lead->reschedule_count + 1,
                'rescheduled_at' => now(),
            ]);
        });

        $fresh = $this->ownChild($request, $child);
        try {
            $parent = $request->user();
            if ($parent->phone) {
                $when = $fresh->trialSlot?->starts_at?->copy()->setTimezone(config('app.display_timezone'))->format('d/m/Y H:i') ?? '';
                app(QontakWhatsAppService::class)->send(
                    $parent->phone,
                    $parent->name,
                    'trial_rescheduled',
                    "Jadwal trial {$fresh->name} berhasil dipindahkan ke {$when} WIB ({$fresh->branch?->name}).",
                    $fresh->branch_id,
                    $parent
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return new ParentChildResource($fresh);
    }

    private function ownChild(Request $request, int $id): Lead
    {
        return Lead::where('parent_id', $request->user()->id)->with(self::WITH)->findOrFail($id);
    }
}
