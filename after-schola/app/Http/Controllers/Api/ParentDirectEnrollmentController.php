<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParentInvoiceResource;
use App\Models\Branch;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\MakeupClassCredit;
use App\Models\Program;
use App\Models\Registration;
use App\Models\Student;
use App\Support\InvoiceIssuer;
use App\Support\OperationalPolicy;
use App\Support\ParentNotifier;
use App\Support\QontakWhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Direct parent enrollment without trial (M-11, M-33, M-34, B-05, MF-16)
 * & strict Student Portal PIN activation gate (DEF-03: only paid + active enrolled students!).
 */
class ParentDirectEnrollmentController extends Controller
{
    public function store(Request $request, InvoiceIssuer $issuer, ParentNotifier $notifier, QontakWhatsAppService $whatsapp): JsonResponse
    {
        if (! OperationalPolicy::allowDirectEnrollment()) {
            throw ValidationException::withMessages([
                'program_id' => ['Pendaftaran langsung tanpa trial sedang dinonaktifkan oleh manajemen. Silakan daftar melalui sesi trial gratis.'],
            ]);
        }

        $data = $request->validate([
            'student_name' => ['required', 'string', 'max:150'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['nullable', 'date', 'before:today', 'after:1995-01-01'],
            'gender' => ['nullable', 'in:L,P'],
            'education_level' => ['required', 'in:sd,smp,sma'],
            'origin_school' => ['required', 'string', 'max:150'],
            'origin_class' => ['nullable', 'string', 'max:60'],
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'preferred_class_group_id' => ['nullable', 'integer', Rule::exists('class_groups', 'id')],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'parent_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'medical_notes' => ['nullable', 'string', 'max:1000'],
            'device_readiness' => ['nullable', 'string', 'max:60'],
            'prior_experience' => ['nullable', 'string', 'max:60'],
            'portfolio_consent' => ['sometimes', 'boolean'],
            'consent' => ['accepted'],
        ]);

        $parent = $request->user();
        $program = Program::findOrFail($data['program_id']);
        $branch = Branch::findOrFail($data['branch_id']);

        // M-34: Strict education level lock.
        if (! $program->matchesEducationLevel($data['education_level'])) {
            throw ValidationException::withMessages([
                'program_id' => ["Program {$program->name} khusus jenjang {$program->jenjang}, tidak sesuai dengan jenjang ".strtoupper($data['education_level']).'.'],
            ]);
        }

        $normName = mb_strtolower(trim($data['student_name']));

        // MF-16: Prevent registering a brand-new enrollment if this child is already active in the same program & branch.
        $alreadyActive = Enrollment::where('status', 'aktif')
            ->whereHas('student', fn ($q) => $q->where('parent_id', $parent->id)->whereRaw('LOWER(TRIM(name)) = ?', [$normName]))
            ->whereHas('classGroup', fn ($q) => $q->where('program_id', $program->id)->where('branch_id', $branch->id))
            ->exists();

        if ($alreadyActive) {
            throw ValidationException::withMessages([
                'program_id' => ["{$data['student_name']} sudah aktif di program {$program->name} ({$branch->name}). Gunakan fitur Perpanjangan Paket pada halaman Detail Anak."],
            ]);
        }

        // B-05: Reuse existing unpaid invoice if parent submits the same direct enrollment again.
        $existingUnpaid = Invoice::ownedBy($parent)
            ->where('status', 'unpaid')
            ->whereHas('registration', fn ($q) => $q
                ->where('program_id', $program->id)
                ->where('branch_id', $branch->id)
                ->whereRaw('LOWER(TRIM(student_name)) = ?', [$normName]))
            ->with('registration.program', 'payments', 'gatewayTransactions')
            ->latest('id')
            ->first();

        if ($existingUnpaid) {
            return response()->json([
                'data' => [
                    'lead_id' => $existingUnpaid->registration?->lead_id,
                    'registration_id' => $existingUnpaid->registration_id,
                    'reused_existing' => true,
                    'invoice' => (new ParentInvoiceResource($existingUnpaid))->resolve(),
                    'gateway' => [
                        'provider' => 'midtrans',
                        'mode' => config('services.midtrans.mode', 'mock'),
                        'client_key' => config('services.midtrans.client_key', ''),
                        'is_production' => (bool) config('services.midtrans.is_production', false),
                    ],
                ],
            ], 200);
        }

        $phone = trim((string) ($data['parent_phone'] ?? '')) ?: ($parent->phone ?: '-');

        [$lead, $registration, $invoice] = DB::transaction(function () use ($data, $parent, $program, $branch, $phone, $normName, $issuer) {
            $student = Student::where('parent_id', $parent->id)
                ->where('branch_id', $branch->id)
                ->whereRaw('LOWER(TRIM(name)) = ?', [$normName])
                ->first();

            if (! $student) {
                $student = Student::create([
                    'name' => trim($data['student_name']),
                    'branch_id' => $branch->id,
                    'parent_id' => $parent->id,
                    'origin_class' => ! empty($data['origin_class']) ? trim((string) $data['origin_class']) : null,
                    'pin_enabled' => false,
                ]);
            }

            $lead = Lead::create([
                'name' => trim($data['student_name']),
                'birth_date' => $data['birth_date'] ?? null,
                'gender' => $data['gender'] ?? null,
                'education_level' => $data['education_level'],
                'origin_class' => ! empty($data['origin_class']) ? trim((string) $data['origin_class']) : null,
                'origin_school' => trim($data['origin_school']),
                'parent_email' => $parent->email,
                'parent_id' => $parent->id,
                'branch_id' => $branch->id,
                'program_id' => $program->id,
                'status' => 'leads',
                'consented_at' => now(),
            ]);

            $columns = array_flip(Schema::getColumnListing('registrations'));
            $regPayload = array_intersect_key([
                'lead_id' => $lead->id,
                'student_id' => $student->id,
                'branch_id' => $branch->id,
                'program_id' => $program->id,
                'preferred_class_group_id' => $data['preferred_class_group_id'] ?? null,
                'student_name' => trim($data['student_name']),
                'nickname' => ! empty($data['nickname']) ? trim((string) $data['nickname']) : null,
                'birth_date' => $data['birth_date'] ?? null,
                'gender' => $data['gender'] ?? null,
                'education_level' => $data['education_level'],
                'origin_school' => trim($data['origin_school']),
                'origin_class' => ! empty($data['origin_class']) ? trim((string) $data['origin_class']) : null,
                'parent_name' => $parent->name,
                'parent_email' => $parent->email,
                'parent_phone' => $phone,
                'parent_address' => ! empty($data['parent_address']) ? trim((string) $data['parent_address']) : null,
                'emergency_contact_name' => ! empty($data['emergency_contact_name']) ? trim((string) $data['emergency_contact_name']) : null,
                'emergency_contact_phone' => ! empty($data['emergency_contact_phone']) ? trim((string) $data['emergency_contact_phone']) : null,
                'medical_notes' => ! empty($data['medical_notes']) ? trim((string) $data['medical_notes']) : null,
                'device_readiness' => ! empty($data['device_readiness']) ? trim((string) $data['device_readiness']) : null,
                'prior_experience' => ! empty($data['prior_experience']) ? trim((string) $data['prior_experience']) : null,
                'portfolio_consent' => (bool) ($data['portfolio_consent'] ?? false),
                'status' => 'terverifikasi',
                'verified_at' => now(),
                'type' => 'baru',
            ], $columns);

            $registration = Registration::create($regPayload);
            $invoice = $issuer->issue($registration, $program);

            return [$lead, $registration, $invoice];
        });

        $amount = 'Rp '.number_format((float) $invoice->amount, 0, ',', '.');
        $msg = "Pendaftaran langsung {$registration->student_name} untuk {$program->name} berhasil! Tagihan {$invoice->number} ({$amount}) siap dibayar instan via QRIS/VA.";
        $notifier->notify($parent, 'direct_enrollment_created', 'Tagihan pendaftaran siap dibayar', $msg, ['lead_id' => $lead->id, 'invoice_id' => $invoice->id]);
        if ($phone !== '-') {
            $whatsapp->send($phone, $parent->name, 'direct_enrollment_created', $msg, $branch->id, $parent);
        }

        return response()->json([
            'data' => [
                'lead_id' => $lead->id,
                'registration_id' => $registration->id,
                'invoice' => (new ParentInvoiceResource($invoice->load('registration.program', 'payments', 'gatewayTransactions')))->resolve(),
                'gateway' => [
                    'provider' => 'midtrans',
                    'mode' => config('services.midtrans.mode', 'mock'),
                    'client_key' => config('services.midtrans.client_key', ''),
                    'is_production' => (bool) config('services.midtrans.is_production', false),
                ],
            ],
        ], 201);
    }

    /**
     * DEF-03 GATE: Only students with an ACTIVE class enrollment (paid & placed) appear in the Student Portal PIN panel!
     */
    public function learningExtras(Request $request): JsonResponse
    {
        $parent = $request->user();
        $allStudents = Student::where('parent_id', $parent->id)->orderBy('name')->get();
        $studentIds = $allStudents->pluck('id');

        $alertThreshold = OperationalPolicy::lowQuotaAlertThreshold();
        $activeEnrollments = Enrollment::whereIn('student_id', $studentIds)
            ->where('status', 'aktif')
            ->with(['student:id,name,student_code,pin_enabled', 'classGroup.program:id,name,sessions_quota', 'classGroup.branch:id,name'])
            ->get();

        $activeStudentIds = $activeEnrollments->pluck('student_id')->unique()->all();
        $portalEligibleStudents = $allStudents->whereIn('id', $activeStudentIds)->values();
        foreach ($portalEligibleStudents as $s) {
            $s->ensureStudentCode();
        }

        $quotas = $activeEnrollments->map(function (Enrollment $e) use ($alertThreshold) {
            $quota = $e->sessions_quota ?? $e->classGroup?->program?->sessions_quota;
            $used = (int) $e->sessions_used;

            return [
                'enrollment_id' => $e->id,
                'student_id' => $e->student_id,
                'student_name' => $e->student?->name,
                'class_name' => $e->classGroup?->name,
                'program_name' => $e->classGroup?->program?->name,
                'branch_name' => $e->classGroup?->branch?->name,
                'sessions_quota' => $quota,
                'sessions_used' => $used,
                'sessions_remaining' => $quota !== null ? max(0, $quota - $used) : null,
                'needs_renewal' => $quota !== null && ($quota - $used) <= $alertThreshold,
            ];
        })->values();

        $credits = MakeupClassCredit::whereIn('student_id', $activeStudentIds)
            ->whereIn('status', ['available', 'scheduled'])
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', today()))
            ->with(['student:id,name', 'makeupSession.classGroup:id,name'])
            ->latest('id')
            ->get()
            ->map(fn (MakeupClassCredit $c) => [
                'id' => $c->id,
                'student_id' => $c->student_id,
                'student_name' => $c->student?->name,
                'status' => $c->status,
                'expires_at' => $c->expires_at?->toDateString(),
                'makeup_session' => $c->makeupSession ? [
                    'date' => $c->makeupSession->date?->toDateString(),
                    'start_time' => substr((string) $c->makeupSession->start_time, 0, 5),
                    'class_name' => $c->makeupSession->classGroup?->name,
                ] : null,
            ])->values();

        return response()->json([
            'data' => [
                'students' => $portalEligibleStudents->map(fn (Student $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'student_code' => $s->student_code,
                    'pin_enabled' => (bool) $s->pin_enabled,
                ])->values(),
                'quotas' => $quotas,
                'makeup_credits' => $credits,
            ],
        ]);
    }
}
