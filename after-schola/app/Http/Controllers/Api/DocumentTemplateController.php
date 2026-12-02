<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DocumentTemplate;
use App\Support\AuditLogger;
use App\Support\BrandStudio;
use App\Support\OperationalPolicy;
use App\Support\QrCodeSvg;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Role-owned PDF Document Template customization + Live Sample PDF Preview:
 * - Academic (review reports / manage programs): report, certificate
 * - Finance (manage invoices): receipt
 * - HR (manage payroll): payslip
 */
class DocumentTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $brand = BrandStudio::brand();
        $list = [];
        foreach (DocumentTemplate::DOC_TYPES as $type) {
            if ($this->canManage($request->user(), $type)) {
                $list[] = BrandStudio::serializeTemplate(BrandStudio::template($type), $brand);
            }
        }

        if ($list === []) {
            abort(403, 'Anda tidak memiliki akses ke template dokumen.');
        }

        return response()->json(['data' => $list]);
    }

    public function show(Request $request, string $docType): JsonResponse
    {
        $this->assertValidTypeAndAccess($request->user(), $docType);

        return response()->json([
            'data' => BrandStudio::serializeTemplate(BrandStudio::template($docType)),
        ]);
    }

    public function update(Request $request, string $docType): JsonResponse
    {
        $this->assertValidTypeAndAccess($request->user(), $docType);
        $tpl = BrandStudio::template($docType);

        $data = $request->validate([
            'use_global_logo' => ['sometimes', 'boolean'],
            'theme_variant' => ['sometimes', Rule::in(DocumentTemplate::THEME_VARIANTS)],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body_template' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'signatory_1_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'signatory_1_role' => ['sometimes', 'nullable', 'string', 'max:120'],
            'signatory_2_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'signatory_2_role' => ['sometimes', 'nullable', 'string', 'max:120'],
            'show_stamp' => ['sometimes', 'boolean'],
            'show_qr' => ['sometimes', 'boolean'],
            'show_attendance_section' => ['sometimes', 'boolean'],
            'show_sel_section' => ['sometimes', 'boolean'],
            'show_project_section' => ['sometimes', 'boolean'],
            'footer_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'custom_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:3072'],
            'signature_1' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'signature_2' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'stamp' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'remove_custom_logo' => ['sometimes', 'boolean'],
            'remove_signature_1' => ['sometimes', 'boolean'],
            'remove_signature_2' => ['sometimes', 'boolean'],
            'remove_stamp' => ['sometimes', 'boolean'],
        ]);

        foreach ([
            'custom_logo' => ['col' => 'custom_logo_path', 'remove' => 'remove_custom_logo'],
            'signature_1' => ['col' => 'signature_1_path', 'remove' => 'remove_signature_1'],
            'signature_2' => ['col' => 'signature_2_path', 'remove' => 'remove_signature_2'],
            'stamp' => ['col' => 'stamp_path', 'remove' => 'remove_stamp'],
        ] as $field => $cfg) {
            $col = $cfg['col'];
            $removeKey = $cfg['remove'];

            if ($request->boolean($removeKey) && ! $request->hasFile($field)) {
                if ($tpl->{$col} && Storage::disk('public')->exists($tpl->{$col})) {
                    Storage::disk('public')->delete($tpl->{$col});
                }
                $data[$col] = null;
            }

            if ($file = $request->file($field)) {
                if ($tpl->{$col} && Storage::disk('public')->exists($tpl->{$col})) {
                    Storage::disk('public')->delete($tpl->{$col});
                }
                $data[$col] = $file->storeAs('doc-templates', "{$docType}-{$field}-".Str::uuid().'.'.$file->extension(), 'public');
            }
            unset($data[$field], $data[$removeKey]);
        }

        $data['updated_by'] = $request->user()->id;
        $tpl->update($data);

        AuditLogger::record($request, 'document_template.updated', 'DocumentTemplate', $tpl->id, "Memperbarui template dokumen {$docType}");

        return response()->json([
            'data' => BrandStudio::serializeTemplate($tpl->fresh()),
        ]);
    }

    /** Generate a real DomPDF sample preview using the currently saved Logo, Signatures & Stamp. */
    public function previewPdf(Request $request, string $docType)
    {
        $this->assertValidTypeAndAccess($request->user(), $docType);
        $ctx = BrandStudio::pdfContext($docType);
        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $now = now($tz);

        if ($docType === 'payslip') {
            $run = (object) [
                'period_month' => $now->format('Y-m'),
                'period_start' => $now->copy()->startOfMonth(),
                'period_end' => $now->copy()->endOfMonth(),
                'status' => 'finalized',
            ];
            $item = (object) [
                'employee_code' => 'EMP-BDG-0001',
                'employee_name' => 'Rizky Pratama (Contoh Pratinjau)',
                'branch' => (object) ['name' => 'Cabang Bandung'],
                'employment_type' => 'pkwt',
                'ptkp_status' => 'TK/0',
                'ter_category' => 'TER A',
                'ter_rate_percent' => 1.5,
                'bank_name' => 'BCA',
                'bank_account_number' => '1234567890',
                'base_salary' => 4500000,
                'fixed_allowance' => 500000,
                'variable_allowance' => 350000,
                'sessions_utama' => 12,
                'sessions_asisten' => 2,
                'sessions_pengganti' => 1,
                'teaching_honor' => 1650000,
                'overtime_minutes' => 120,
                'overtime_pay' => 120000,
                'bonus_amount' => 0,
                'reimbursement_total' => 150000,
                'gross_income' => 7270000,
                'bpjs_kesehatan_employee' => 50000,
                'bpjs_jht_employee' => 100000,
                'bpjs_jp_employee' => 50000,
                'taxable_gross' => 7120000,
                'pph21_amount' => 106800,
                'other_deductions' => 0,
                'total_deductions' => 306800,
                'net_salary' => 6963200,
                'bpjs_kesehatan_company' => 200000,
                'bpjs_jht_company' => 185000,
                'bpjs_jp_company' => 100000,
                'bpjs_jkk_company' => 12000,
                'bpjs_jkm_company' => 15000,
            ];

            return Pdf::loadView('exports.payslip', ['item' => $item, 'run' => $run] + $ctx)
                ->setPaper('a4')
                ->download('pratinjau-slip-gaji.pdf');
        }

        if ($docType === 'receipt') {
            $invoice = (object) [
                'number' => 'INV/BDG/'.$now->format('Ym').'/0001',
                'subtotal' => 750000,
                'discount_amount' => 75000,
                'voucher_code' => 'EARLYBIRD10',
                'amount' => 675000,
                'paid_at' => $now,
            ];
            $registration = (object) [
                'parent_name' => 'Ibu Dewi Wijaya (Contoh Pratinjau)',
                'student_name' => 'Hana Wijaya',
                'program' => (object) ['name' => 'Coding Kids Scratch & Game'],
            ];

            return Pdf::loadView('exports.receipt', [
                'invoice' => $invoice,
                'registration' => $registration,
                'branch' => (object) ['name' => 'Cabang Bandung'],
                'payment' => (object) ['method' => 'Midtrans QRIS'],
                'refundPolicy' => OperationalPolicy::current()->refund_policy_summary,
            ] + $ctx)->setPaper('a5', 'landscape')->download('pratinjau-kuitansi.pdf');
        }

        $branch = (object) ['name' => 'Cabang Bandung', 'address' => $ctx['brand']->office_address ?? 'Kota Bandung'];
        $criteria = collect([
            (object) ['id' => 1, 'name' => 'Logika Algoritma & Pemecahan Masalah', 'max_score' => 10, 'pivot' => (object) ['score' => 9]],
            (object) ['id' => 2, 'name' => 'Kreativitas & Desain Proyek', 'max_score' => 10, 'pivot' => (object) ['score' => 9]],
            (object) ['id' => 3, 'name' => 'Kolaborasi & Komunikasi Presentasi', 'max_score' => 10, 'pivot' => (object) ['score' => 8]],
        ]);
        $evaluation = (object) [
            'period' => $now->format('Y-m'),
            'summary' => 'Ananda menunjukkan perkembangan sangat baik dalam merancang logika game interaktif dan percaya diri saat mempresentasikan karyanya di depan kelas.',
            'evaluator' => (object) ['name' => $ctx['template']->signatory_1_name ?: 'Trainer Pembimbing'],
            'report' => (object) ['sent_at' => $now, 'certificate_code' => 'AS-CERT-PREVIEW-2026'],
            'criteria' => $criteria,
            'enrollment' => (object) [
                'student' => (object) ['name' => 'Hana Wijaya (Contoh Pratinjau)'],
                'classGroup' => (object) [
                    'name' => 'Coding Kids A — Sabtu Pagi',
                    'branch' => $branch,
                    'level' => (object) ['name' => 'Beginner'],
                    'program' => (object) [
                        'name' => 'Coding Kids',
                        'rubricCriteria' => $criteria,
                    ],
                ],
            ],
        ];

        if ($docType === 'certificate') {
            $tpl = $ctx['template'];
            $verifyUrl = rtrim((string) config('app.frontend_url'), '/').'/verifikasi-sertifikat/AS-CERT-PREVIEW-2026';
            $renderedBody = BrandStudio::interpolate((string) ($tpl->body_template ?: BrandStudio::defaultTemplate('certificate')['body_template']), [
                'student.name' => $evaluation->enrollment->student->name,
                'program.name' => $evaluation->enrollment->classGroup->program->name,
                'level.name' => $evaluation->enrollment->classGroup->level->name,
                'class_group' => $evaluation->enrollment->classGroup->name,
                'period' => $evaluation->period,
                'branch.name' => $branch->name,
            ]);

            return Pdf::loadView('exports.certificate', [
                'evaluation' => $evaluation,
                'report' => $evaluation->report,
                'branch' => $branch,
                'program' => $evaluation->enrollment->classGroup->program,
                'level' => $evaluation->enrollment->classGroup->level,
                'masteryPct' => 87,
                'verifyUrl' => $verifyUrl,
                'qrDataUri' => QrCodeSvg::dataUri($verifyUrl, 96),
                'renderedBody' => $renderedBody,
            ] + $ctx)->setPaper('a4', 'landscape')->download('pratinjau-sertifikat.pdf');
        }

        $featuredProject = (object) [
            'project_title' => 'Game Petualangan Luar Angkasa',
            'portfolio_category' => 'Game 2D',
            'note' => 'Berhasil membangun 3 level permainan lengkap dengan sistem skor dan suara.',
            'project_url' => 'https://scratch.mit.edu/projects/preview-afterschola',
        ];

        return Pdf::loadView('exports.report', [
            'evaluation' => $evaluation,
            'branch' => $branch,
            'attendanceSummary' => ['hadir' => 7, 'izin' => 1, 'sakit' => 0, 'alpha' => 0, 'total' => 8],
            'featuredProject' => $featuredProject,
            'projectQrUri' => QrCodeSvg::dataUri($featuredProject->project_url, 72),
            'predicateFn' => fn (float $pct) => OperationalPolicy::reportPredicate($pct),
        ] + $ctx)->setPaper('a4')->download('pratinjau-raport.pdf');
    }

    private function assertValidTypeAndAccess($user, string $docType): void
    {
        if (! in_array($docType, DocumentTemplate::DOC_TYPES, true)) {
            abort(404);
        }
        if (! $this->canManage($user, $docType)) {
            abort(403, 'Anda tidak berwenang mengubah template dokumen ini.');
        }
    }

    private function canManage($user, string $docType): bool
    {
        return match ($docType) {
            'report', 'certificate' => $user->canAny(['review reports', 'manage programs']),
            'receipt' => $user->can('manage invoices'),
            'payslip' => $user->can('manage payroll'),
            default => false,
        };
    }
}
