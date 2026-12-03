<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProgressReport;
use App\Support\QrCodeSvg;
use Illuminate\Http\JsonResponse;

/**
 * Public QR certificate verification endpoint.
 * MF-50: If a previously published report is currently reopened (status != terkirim),
 * clearly reports "under_revision" instead of claiming valid!
 */
class PublicCertificateController extends Controller
{
    public function show(string $code): JsonResponse
    {
        $clean = strtoupper(trim($code));

        $report = ProgressReport::whereNotNull('certificate_code')
            ->whereRaw('UPPER(certificate_code) = ?', [$clean])
            ->with([
                'evaluation.enrollment.student:id,name',
                'evaluation.enrollment.classGroup.program:id,name,jenjang',
                'evaluation.enrollment.classGroup.level:id,name',
                'evaluation.enrollment.classGroup.branch:id,name',
                'evaluation.evaluator:id,name',
                'evaluation.criteria',
            ])
            ->firstOrFail();

        if ($report->status !== 'terkirim') {
            return response()->json([
                'data' => [
                    'valid' => false,
                    'status' => 'under_revision',
                    'certificate_code' => $report->certificate_code,
                    'message' => 'Sertifikat ini sedang dalam pembaruan atau revisi oleh tim Akademik After Schola.',
                ],
            ]);
        }

        $eval = $report->evaluation;
        $group = $eval->enrollment->classGroup;
        $criteria = $eval->criteria->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->pivot?->criterion_name_snapshot ?: $c->name,
            'score' => $c->pivot?->score !== null ? (float) $c->pivot->score : null,
            'max_score' => (float) ($c->pivot?->max_score_snapshot ?: $c->max_score),
        ])->values();

        $sumScore = $criteria->sum(fn ($c) => (float) ($c['score'] ?? 0));
        $sumMax = $criteria->sum(fn ($c) => (float) $c['max_score']);
        $masteryPct = $sumMax > 0 ? (int) round(($sumScore / $sumMax) * 100) : null;

        return response()->json([
            'data' => [
                'valid' => true,
                'status' => 'published',
                'certificate_code' => $report->certificate_code,
                'verify_url' => rtrim((string) config('app.frontend_url'), '/').'/verifikasi-sertifikat/'.$report->certificate_code,
                'qr_data_uri' => QrCodeSvg::dataUri(rtrim((string) config('app.frontend_url'), '/').'/verifikasi-sertifikat/'.$report->certificate_code, 140),
                'student_name' => $eval->enrollment->student->name,
                'program_name' => $group->program?->name,
                'jenjang' => $group->program?->jenjang,
                'level_name' => $group->level?->name,
                'class_group' => $group->name,
                'branch_name' => $group->branch?->name,
                'period' => $eval->period,
                'evaluator_name' => $eval->evaluator?->name,
                'issued_at' => $report->sent_at?->toDateString(),
                'mastery_pct' => $masteryPct,
                'summary' => $eval->summary,
                'criteria' => $criteria,
            ],
        ]);
    }
}
