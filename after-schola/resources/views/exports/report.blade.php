<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    @php($primary = $brand->primary_color ?? '#0B2A5B')
    @php($accent = $brand->accent_color ?? '#F8B21B')
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 10.5px; color: #182235; margin: 14px; }
        .kop { border-bottom: 3px solid {{ $primary }}; padding-bottom: 10px; margin-bottom: 12px; }
        .kop-tbl { width: 100%; border-collapse: collapse; }
        .logo { max-height: 44px; max-width: 110px; }
        .brand-name { font-size: 16px; font-weight: bold; color: {{ $primary }}; margin: 0; }
        .brand-sub { font-size: 9.5px; color: #475569; margin-top: 2px; }
        .doc-title { text-align: center; font-size: 13.5px; font-weight: bold; color: {{ $primary }}; margin: 8px 0 2px; letter-spacing: 0.5px; }
        .doc-sub { text-align: center; font-size: 9.5px; color: #64748b; margin-bottom: 10px; }
        .box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; }
        table.meta { width: 100%; border-collapse: collapse; }
        table.meta td { padding: 2px 4px; font-size: 10px; }
        table.meta td.lbl { width: 18%; color: #64748b; }
        table.att { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.att th, table.att td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: center; font-size: 9.5px; }
        table.att th { background: #eff6ff; color: {{ $primary }}; }
        h3 { font-size: 10.5px; color: {{ $primary }}; text-transform: uppercase; letter-spacing: 0.5px; margin: 10px 0 4px; }
        table.scores { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.scores th { background: {{ $primary }}; color: #fff; padding: 5px 6px; text-align: left; font-size: 9.5px; }
        table.scores td { border: 1px solid #cbd5e1; padding: 5px 6px; font-size: 9.5px; }
        .num { text-align: center; width: 11%; }
        .pred { text-align: center; width: 28%; font-weight: bold; color: {{ $primary }}; }
        .project-box { border: 1px solid #bfdbfe; background: #eff6ff; padding: 8px 10px; margin-bottom: 10px; page-break-inside: avoid; }
        .summary { border: 1px solid #cbd5e1; padding: 8px 10px; background: #fff; line-height: 1.5; }
        .sig-block { page-break-inside: avoid; }
        .sigs { width: 100%; table-layout: fixed; border-collapse: collapse; margin-top: 16px; page-break-inside: avoid; }
        .sigs td { width: 33.33%; text-align: center; vertical-align: bottom; font-size: 9.5px; color: #475569; padding: 2px 4px; }
        .sig-img { max-height: 46px; max-width: 130px; width: auto; height: auto; display: block; margin: 0 auto 3px; }
        .stamp-img { max-height: 58px; max-width: 84px; width: auto; height: auto; display: block; margin: 0 auto; }
        .sig-line { border-top: 1px solid #94a3b8; width: 135px; margin: 4px auto; }
        .foot { margin-top: 12px; font-size: 8.5px; color: #64748b; text-align: center; }
    </style>
</head>
<body>
    <div class="kop">
        <table class="kop-tbl">
            <tr>
                <td style="width:72%;">
                    @if(!empty($logoDataUri))<img src="{{ $logoDataUri }}" class="logo" alt="Logo" />@endif
                    <div class="brand-name">{{ $brand->brand_name ?? 'AfterSchola' }}</div>
                    <div class="brand-sub">{{ $branch?->name ?? ($brand->tagline ?? '') }} @if($branch?->address) • {{ $branch->address }} @endif</div>
                </td>
                <td style="width:28%; text-align:right; vertical-align:top; font-size:9px; color:#475569;">
                    <strong>Periode:</strong> {{ $evaluation->period }}<br />
                    <strong>Terbit:</strong> {{ $evaluation->report?->sent_at?->timezone(config('app.display_timezone'))->format('d/m/Y') ?? now()->format('d/m/Y') }}
                </td>
            </tr>
        </table>
    </div>

    <div class="doc-title">{{ $template->title ?? 'RAPORT PERKEMBANGAN PESERTA DIDIK' }}</div>
    @if(!empty($template->subtitle))<div class="doc-sub">{{ $template->subtitle }}</div>@endif

    <div class="box">
        <table class="meta">
            <tr>
                <td class="lbl">Nama Siswa</td><td><strong>{{ $evaluation->enrollment->student->name }}</strong></td>
                <td class="lbl">Program</td><td><strong>{{ $evaluation->enrollment->classGroup->program->name }}</strong></td>
            </tr>
            <tr>
                <td class="lbl">Kelas / Level</td><td>{{ $evaluation->enrollment->classGroup->name }} @if($evaluation->enrollment->classGroup->level) ({{ $evaluation->enrollment->classGroup->level->name }}) @endif</td>
                <td class="lbl">Pengajar</td><td>{{ $evaluation->evaluator?->name ?? '-' }}</td>
            </tr>
        </table>
    </div>

    @if(($template->show_attendance_section ?? true) && isset($attendanceSummary))
        <h3>A. Rekap Kehadiran (4 Status)</h3>
        <table class="att">
            <tr><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Alpha</th><th>Total Sesi</th><th>Persentase Hadir</th></tr>
            <tr>
                <td><strong>{{ $attendanceSummary['hadir'] }}</strong></td>
                <td>{{ $attendanceSummary['izin'] }}</td>
                <td>{{ $attendanceSummary['sakit'] }}</td>
                <td>{{ $attendanceSummary['alpha'] }}</td>
                <td>{{ $attendanceSummary['total'] }}</td>
                <td><strong>{{ $attendanceSummary['total'] > 0 ? round(($attendanceSummary['hadir'] / $attendanceSummary['total']) * 100).'%' : '-' }}</strong></td>
            </tr>
        </table>
    @endif

    <h3>B. Capaian Kompetensi &amp; Predikat</h3>
    @php($scoredById = $evaluation->criteria->keyBy('id'))
    <table class="scores">
        <tr><th>Kriteria Penilaian</th><th class="num">Skor</th><th class="num">Maks.</th><th class="pred">Predikat</th></tr>
        @foreach ($evaluation->enrollment->classGroup->program->rubricCriteria as $criterion)
            @php($scored = $scoredById->get($criterion->id))
            @php($pivot = $scored?->pivot)
            @php($critName = ($pivot->criterion_name_snapshot ?? null) ?: $criterion->name)
            @php($maxScore = ($pivot->max_score_snapshot ?? null) ?: $criterion->max_score)
            @php($val = $pivot?->score)
            @php($pct = ($val !== null && $maxScore > 0) ? ((float) $val / (float) $maxScore) * 100 : null)
            @php($pred = $pct !== null && isset($predicateFn) ? $predicateFn($pct) : null)
            <tr>
                <td>{{ $critName }}</td>
                <td class="num">{{ $val ?? '-' }}</td>
                <td class="num">{{ $maxScore }}</td>
                <td class="pred">{{ $pred ? $pred['code'].' — '.$pred['label'] : '-' }}</td>
            </tr>
        @endforeach
    </table>

    @if(($template->show_project_section ?? true) && !empty($featuredProject))
        <h3>C. Bukti Proyek / Karya Siswa</h3>
        <div class="project-box">
            <table style="width:100%; border-collapse:collapse;">
                <tr>
                    <td style="vertical-align:top;">
                        <strong>{{ $featuredProject->project_title }}</strong>
                        @if($featuredProject->portfolio_category) ({{ $featuredProject->portfolio_category }}) @endif<br />
                        <span>{{ $featuredProject->note }}</span>
                        @if($featuredProject->project_url)<br /><span style="font-size:8.5px; color:#1d4ed8;">Link Demo: {{ $featuredProject->project_url }}</span>@endif
                    </td>
                    @if(!empty($projectQrUri))<td style="width:76px; text-align:right;"><img src="{{ $projectQrUri }}" style="width:62px; height:62px;" alt="QR Karya" /></td>@endif
                </tr>
            </table>
        </div>
    @endif

    <h3>Ringkasan, Kekuatan &amp; Rekomendasi Trainer</h3>
    <div class="summary">{{ $evaluation->summary }}</div>

    <div class="sig-block">
        <table class="sigs">
            <tr>
                <td>
                    @if(!empty($sig1DataUri))<img src="{{ $sig1DataUri }}" class="sig-img" alt="TTD 1" />@else<div style="height:34px;"></div>@endif
                    <div class="sig-line"></div>
                    <strong>{{ $evaluation->evaluator?->name ?? ($template->signatory_1_name ?? 'Trainer Pembimbing') }}</strong><br />
                    {{ $template->signatory_1_role ?? 'Trainer Pembimbing' }}
                </td>
                <td>
                    @if(($template->show_stamp ?? true) && !empty($stampDataUri))<img src="{{ $stampDataUri }}" class="stamp-img" alt="Stempel" />@endif
                </td>
                <td>
                    @if(!empty($sig2DataUri))<img src="{{ $sig2DataUri }}" class="sig-img" alt="TTD 2" />@else<div style="height:34px;"></div>@endif
                    <div class="sig-line"></div>
                    <strong>{{ $template->signatory_2_name ?? 'Koordinator Akademik' }}</strong><br />
                    {{ $template->signatory_2_role ?? ($branch?->name ?? ($brand->brand_name ?? 'AfterSchola')) }}
                </td>
            </tr>
        </table>
        <div class="foot">{{ $template->footer_note ?? 'Laporan ini diterbitkan otomatis oleh sistem AfterSchola.' }}</div>
    </div>
</body>
</html>
