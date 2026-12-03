<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParentRegistrationResource;
use App\Models\Lead;
use App\Models\Program;
use App\Models\Registration;
use App\Models\TrialEvaluation;
use App\Models\User;
use App\Support\EnrollmentFlow;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Portal Orang Tua (ORT-06, ORT-07): pendaftaran resmi per anak dengan kunci jenjang (M-34) & auto-fill dari trial (M-33).
 */
class ParentRegistrationController extends Controller
{
    public function __construct(private EnrollmentFlow $flow) {}

    public function show(Request $request, int $child)
    {
        $lead = $this->ownChild($request, $child);
        $evaluation = $this->evaluationOf($lead);

        $registration = $evaluation->decision?->registration
            ?? $this->flow->editableRegistration($evaluation)
            ?? $this->prefill($lead, $evaluation, $request->user());

        return $this->respond($registration, $lead->education_level);
    }

    public function save(Request $request, int $child)
    {
        $lead = $this->ownChild($request, $child);
        $evaluation = $this->evaluationOf($lead);
        $this->flow->editableRegistration($evaluation);

        $rules = array_merge(EnrollmentFlow::registrationRules(), [
            'gender' => ['nullable', 'in:L,P'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'medical_notes' => ['nullable', 'string', 'max:1000'],
            'device_readiness' => ['nullable', 'string', 'max:60'],
            'portfolio_consent' => ['sometimes', 'boolean'],
        ]);
        $data = $request->validate($rules);

        if (! empty($data['program_id'])) {
            $prog = Program::find($data['program_id']);
            if ($prog && ! $prog->matchesEducationLevel($lead->education_level)) {
                throw ValidationException::withMessages([
                    'program_id' => ["Program {$prog->name} khusus jenjang {$prog->jenjang}, tidak sesuai dengan jenjang ".strtoupper((string) $lead->education_level).'.'],
                ]);
            }
        }

        $saved = $this->flow->saveRegistration($evaluation, $data, $request->user())->fresh();
        $extras = collect($data)->only([
            'gender', 'nickname', 'emergency_contact_name', 'emergency_contact_phone',
            'medical_notes', 'device_readiness', 'portfolio_consent',
        ])->all();
        if ($extras !== []) {
            $saved->update($extras);
        }

        return $this->respond($saved->fresh(), $lead->education_level);
    }

    public function submit(Request $request, int $child)
    {
        $lead = $this->ownChild($request, $child);
        $evaluation = $this->evaluationOf($lead);

        $this->flow->submitRegistration($evaluation);

        return $this->respond($evaluation->decision->registration->fresh(), $lead->education_level);
    }

    private function respond(Registration $registration, ?string $educationLevel = null)
    {
        $programs = Program::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'jenjang', 'price'])
            ->filter(fn (Program $p) => $p->matchesEducationLevel($educationLevel))
            ->values()
            ->map(fn (Program $p) => ['id' => $p->id, 'name' => $p->name, 'jenjang' => $p->jenjang, 'price' => (float) $p->price]);

        return (new ParentRegistrationResource($registration))->additional(['options' => [
            'programs' => $programs,
            'education_level' => $educationLevel,
        ]])->response()->setStatusCode(200);
    }

    private function prefill(Lead $lead, TrialEvaluation $evaluation, User $parent): Registration
    {
        $prevReg = Registration::whereHas('lead', fn ($q) => $q->where('parent_id', $parent->id))
            ->whereNotNull('parent_address')
            ->latest('id')
            ->first();

        return new Registration([
            'student_name' => $lead->name,
            'birth_date' => $lead->birth_date,
            'gender' => $lead->gender,
            'origin_school' => $lead->origin_school,
            'origin_class' => $lead->origin_class ?: $evaluation->origin_class,
            'program_id' => $lead->program_id,
            'parent_name' => $parent->name,
            'parent_phone' => $parent->phone,
            'parent_email' => $parent->email,
            'parent_address' => $prevReg?->parent_address,
            'emergency_contact_name' => $prevReg?->emergency_contact_name,
            'emergency_contact_phone' => $prevReg?->emergency_contact_phone,
        ]);
    }

    private function ownChild(Request $request, int $id): Lead
    {
        return Lead::where('parent_id', $request->user()->id)
            ->with('trialEvaluation.level', 'trialEvaluation.decision.registration')
            ->findOrFail($id);
    }

    private function evaluationOf(Lead $lead): TrialEvaluation
    {
        return $lead->trialEvaluation
            ?? throw ValidationException::withMessages(['decision' => ['Trial belum dievaluasi, pendaftaran belum dapat dibuka.']]);
    }
}
