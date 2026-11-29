<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProgressReport;
use App\Support\QrCodeSvg;
use Illuminate\Http\JsonResponse;

/** Public QR certificate verification endpoint (exposes only non-PII academic credential details). */
class PublicCertificateController extends Controller
{
    public function show(string $code): JsonResponse
    {
        $clean = strtoupper(trim($code));

        $report = ProgressReport::where('status', 'terkirim')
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

        $eval = $report->evaluation;
        $group = $eval->enrollment->classGroup;
        $criteria = $eval->criteria->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'score' => $c->pivot?->score !== null ? (float) $c->pivot->score : null,
            'max_score' => (float) $c->max_score,
        ])->values();

        $sumScore = $criteria->sum(fn ($c) => (float) ($c['score'] ?? 0));
        $sumMax = $criteria->sum(fn ($c) => (float) $c['max_score']);
        $masteryPct = $sumMax > 0 ? (int) round(($sumScore / $sumMax) * 100) : null;

        return response()->json([
            'data' => [
                'valid' => true,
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
