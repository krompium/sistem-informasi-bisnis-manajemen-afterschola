<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EvaluationResource;
use App\Models\Evaluation;
use App\Models\Lead;
use App\Models\ProgressReport;
use App\Models\Registration;
use App\Support\QrCodeSvg;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Portal Orang Tua (ORT-11, BR-17, AC-12 + Patch 14/15): raport terkirim, kode sertifikat digital, QR SVG & PDF.
 */
class ParentReportController extends Controller
{
    public function index(Request $request, int $child)
    {
        $lead = Lead::where('parent_id', $request->user()->id)->findOrFail($child);
        $studentIds = Registration::where('lead_id', $lead->id)->whereNotNull('student_id')->pluck('student_id');

        $evaluations = Evaluation::visibleTo($request->user())
            ->whereHas('enrollment', fn ($enrollment) => $enrollment->whereIn('student_id', $studentIds))
            ->with(EvaluationController::DETAIL)
            ->latest('period')->latest('id')->get();

        $reportsByEval = ProgressReport::whereIn('evaluation_id', $evaluations->pluck('id'))
            ->get()->keyBy('evaluation_id');

        $certificates = [];
        $certificateQrs = [];
        $baseVerify = rtrim((string) config('app.frontend_url'), '/').'/verifikasi-sertifikat/';

        foreach ($evaluations as $ev) {
            $rep = $reportsByEval->get($ev->id);
            if ($rep && $rep->status === 'terkirim') {
                if (! $rep->certificate_code) {
                    $rep->update(['certificate_code' => ProgressReport::generateCertificateCode($ev->id)]);
                }
                $certificates[(string) $ev->id] = $rep->certificate_code;
                $certificateQrs[(string) $ev->id] = QrCodeSvg::dataUri($baseVerify.$rep->certificate_code, 120);
            }
        }

        return EvaluationResource::collection($evaluations)->additional(['meta' => ['certificates' => $certificates, 'certificate_qrs' => $certificateQrs]]);
    }

    public function pdf(Evaluation $evaluation)
    {
        $this->authorize('view', $evaluation);
        $evaluation->load(array_merge(EvaluationController::DETAIL, ['enrollment.classGroup.branch']));

        return Pdf::loadView('exports.report', [
            'evaluation' => $evaluation,
            'branch' => $evaluation->enrollment->classGroup->branch,
        ])->setPaper('a4')
            ->download('raport-'.Str::slug($evaluation->enrollment->student->name).'-'.$evaluation->period.'.pdf');
    }

    /** Official A4 Landscape Achievement Certificate PDF with pure-PHP ISO 18004 QR SVG. */
    public function certificatePdf(Evaluation $evaluation)
    {
        $this->authorize('view', $evaluation);
        $evaluation->load(array_merge(EvaluationController::DETAIL, ['enrollment.classGroup.branch', 'enrollment.classGroup.program', 'enrollment.classGroup.level']));

        $report = ProgressReport::where('evaluation_id', $evaluation->id)->first();
        if (! $report || $report->status !== 'terkirim') {
            abort(404);
        }
        if (! $report->certificate_code) {
            $report->update(['certificate_code' => ProgressReport::generateCertificateCode($evaluation->id)]);
        }

        $sumScore = $evaluation->criteria->sum(fn ($c) => (float) ($c->pivot?->score ?? 0));
        $sumMax = $evaluation->criteria->sum(fn ($c) => (float) $c->max_score);
        $masteryPct = $sumMax > 0 ? (int) round(($sumScore / $sumMax) * 100) : null;
        $verifyUrl = rtrim((string) config('app.frontend_url'), '/').'/verifikasi-sertifikat/'.$report->certificate_code;

        return Pdf::loadView('exports.certificate', [
            'evaluation' => $evaluation,
            'report' => $report,
            'branch' => $evaluation->enrollment->classGroup->branch,
            'program' => $evaluation->enrollment->classGroup->program,
            'level' => $evaluation->enrollment->classGroup->level,
            'masteryPct' => $masteryPct,
            'verifyUrl' => $verifyUrl,
            'qrDataUri' => QrCodeSvg::dataUri($verifyUrl, 96),
        ])->setPaper('a4', 'landscape')
            ->download('sertifikat-'.Str::slug($evaluation->enrollment->student->name).'-'.$evaluation->period.'.pdf');
    }
}
