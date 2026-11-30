<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EvaluationResource;
use App\Models\Evaluation;
use App\Models\Lead;
use App\Models\ProgressNote;
use App\Models\ProgressReport;
use App\Models\Registration;
use App\Models\StudentAttendance;
use App\Support\BrandStudio;
use App\Support\OperationalPolicy;
use App\Support\QrCodeSvg;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Portal Orang Tua (ORT-11 + Patch 14/15/22): raport 6-bagian dinamis, sertifikat QR ISO 18004, & Logo Global. */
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

    /** 6-Part Standard Kids Progress Report PDF backed by BrandStudio & OperationalPolicy predicates. */
    public function pdf(Evaluation $evaluation)
    {
        $this->authorize('view', $evaluation);
        $evaluation->load(array_merge(EvaluationController::DETAIL, ['enrollment.classGroup.branch', 'enrollment.classGroup.level', 'enrollment.classGroup.program.rubricCriteria']));

        $enroll = $evaluation->enrollment;
        $attRows = StudentAttendance::where('student_id', $enroll->student_id)
            ->whereHas('classSession', fn ($q) => $q->where('class_group_id', $enroll->class_group_id))
            ->get(['is_present', 'attendance_status']);

        $attSummary = [
            'hadir' => $attRows->filter(fn ($r) => ($r->attendance_status ?: ($r->is_present ? 'hadir' : 'alpha')) === 'hadir')->count(),
            'izin' => $attRows->where('attendance_status', 'izin')->count(),
            'sakit' => $attRows->where('attendance_status', 'sakit')->count(),
            'alpha' => $attRows->filter(fn ($r) => ($r->attendance_status ?: ($r->is_present ? 'hadir' : 'alpha')) === 'alpha')->count(),
            'total' => $attRows->count(),
        ];

        $featuredProject = ProgressNote::where('student_id', $enroll->student_id)
            ->whereNotNull('project_title')
            ->whereHas('classSession', fn ($q) => $q->where('class_group_id', $enroll->class_group_id))
            ->latest('id')
            ->first();

        $projectQrUri = $featuredProject?->project_url ? QrCodeSvg::dataUri($featuredProject->project_url, 72) : null;

        return Pdf::loadView('exports.report', [
            'evaluation' => $evaluation,
            'branch' => $enroll->classGroup->branch,
            'attendanceSummary' => $attSummary,
            'featuredProject' => $featuredProject,
            'projectQrUri' => $projectQrUri,
            'predicateFn' => fn (float $pct) => OperationalPolicy::reportPredicate($pct),
        ] + BrandStudio::pdfContext('report'))->setPaper('a4')
            ->download('raport-'.Str::slug($enroll->student->name).'-'.$evaluation->period.'.pdf');
    }

    /** Official A4 Landscape Achievement Certificate PDF with Global/Override Logo, Signatures, Stamp & QR SVG. */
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
        $pdfCtx = BrandStudio::pdfContext('certificate');
        $tpl = $pdfCtx['template'];
        $renderedBody = BrandStudio::interpolate((string) ($tpl->body_template ?: BrandStudio::defaultTemplate('certificate')['body_template']), [
            'student.name' => $evaluation->enrollment->student->name,
            'program.name' => $evaluation->enrollment->classGroup->program?->name ?? 'Reguler',
            'level.name' => $evaluation->enrollment->classGroup->level?->name ?? '-',
            'class_group' => $evaluation->enrollment->classGroup->name,
            'period' => $evaluation->period,
            'branch.name' => $evaluation->enrollment->classGroup->branch?->name ?? $pdfCtx['brand']->brand_name,
        ]);

        return Pdf::loadView('exports.certificate', [
            'evaluation' => $evaluation,
            'report' => $report,
            'branch' => $evaluation->enrollment->classGroup->branch,
            'program' => $evaluation->enrollment->classGroup->program,
            'level' => $evaluation->enrollment->classGroup->level,
            'masteryPct' => $masteryPct,
            'verifyUrl' => $verifyUrl,
            'qrDataUri' => QrCodeSvg::dataUri($verifyUrl, 96),
            'renderedBody' => $renderedBody,
        ] + $pdfCtx)->setPaper('a4', 'landscape')
            ->download('sertifikat-'.Str::slug($evaluation->enrollment->student->name).'-'.$evaluation->period.'.pdf');
    }
}
