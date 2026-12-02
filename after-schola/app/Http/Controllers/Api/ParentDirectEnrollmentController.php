<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParentInvoiceResource;
use App\Models\Branch;
use App\Models\Enrollment;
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

/** Direct parent enrollment without trial (guarded by OperationalPolicy) & parent quota/credits/PIN summary. */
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
            'education_level' => ['required', 'in:sd,smp,sma'],
            'origin_school' => ['required', 'string', 'max:150'],
            'origin_class' => ['nullable', 'string', 'max:60'],
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('is_active', true)],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'consent' => ['accepted'],
        ]);

        $parent = $request->user();
        $program = Program::findOrFail($data['program_id']);
        $branch = Branch::findOrFail($data['branch_id']);
        $phone = trim((string) ($data['parent_phone'] ?? '')) ?: ($parent->phone ?: '-');

        [$lead, $registration, $invoice] = DB::transaction(function () use ($data, $parent, $program, $branch, $phone, $issuer) {
            $normName = mb_strtolower(trim($data['student_name']));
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
                ]);
            }
            $student->ensureStudentCode();

            $lead = Lead::create([
                'name' => trim($data['student_name']),
                'education_level' => $data['education_level'],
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
                'student_name' => trim($data['student_name']),
                'education_level' => $data['education_level'],
                'origin_school' => trim($data['origin_school']),
                'origin_class' => ! empty($data['origin_class']) ? trim((string) $data['origin_class']) : null,
                'parent_name' => $parent->name,
                'parent_email' => $parent->email,
                'parent_phone' => $phone,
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
                'invoice' => (new ParentInvoiceResource($invoice->load('registration.program', 'payments')))->resolve(),
                'gateway' => [
                    'provider' => 'midtrans',
                    'mode' => config('services.midtrans.mode', 'mock'),
                    'client_key' => config('services.midtrans.client_key', ''),
                    'is_production' => (bool) config('services.midtrans.is_production', false),
                ],
            ],
        ], 201);
    }

    public function learningExtras(Request $request): JsonResponse
    {
        $parent = $request->user();
        $students = Student::where('parent_id', $parent->id)->orderBy('name')->get();
        foreach ($students as $s) {
            $s->ensureStudentCode();
        }

        $alertThreshold = OperationalPolicy::lowQuotaAlertThreshold();
        $enrollments = Enrollment::whereIn('student_id', $students->pluck('id'))
            ->where('status', 'aktif')
            ->with(['student:id,name,student_code,pin_enabled', 'classGroup.program:id,name,sessions_quota', 'classGroup.branch:id,name'])
            ->get()
            ->map(function (Enrollment $e) use ($alertThreshold) {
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

        $credits = MakeupClassCredit::whereIn('student_id', $students->pluck('id'))
            ->whereIn('status', ['available', 'scheduled'])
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
                'students' => $students->map(fn (Student $s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'student_code' => $s->student_code,
                    'pin_enabled' => (bool) $s->pin_enabled,
                ])->values(),
                'quotas' => $enrollments,
                'makeup_credits' => $credits,
            ],
        ]);
    }
}
