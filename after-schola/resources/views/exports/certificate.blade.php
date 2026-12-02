<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <title>Sertifikat {{ $evaluation->enrollment->student->name }}</title>
  @php($primary = $brand->primary_color ?? '#0B2A5B')
  @php($accent = $brand->accent_color ?? '#F8B21B')
  <style>
    @page { margin: 18px; }
    body { font-family: DejaVu Sans, sans-serif; color: {{ $primary }}; margin: 0; padding: 0; }
    .frame { border: 8px solid {{ $primary }}; padding: 22px 32px; min-height: 495px; background: #ffffff; }
    .inner { border: 2px solid {{ $accent }}; padding: 22px 28px; text-align: center; }
    .logo { max-height: 44px; max-width: 120px; margin-bottom: 6px; }
    .brand { font-size: 13px; font-weight: bold; letter-spacing: 3px; color: {{ $primary }}; text-transform: uppercase; }
    .title { font-size: 28px; font-weight: bold; color: {{ $primary }}; margin: 8px 0 4px; letter-spacing: 1px; }
    .sub { font-size: 11.5px; color: #475569; margin-bottom: 12px; }
    .student { font-size: 27px; font-weight: bold; color: {{ $primary }}; border-bottom: 2px solid {{ $accent }}; display: inline-block; padding: 4px 28px 8px; margin: 6px 0 12px; }
    .desc { font-size: 12.5px; color: #334155; line-height: 1.55; max-width: 650px; margin: 0 auto 14px; }
    .pill { display: inline-block; background: #EFF6FF; border: 1px solid #BFDBFE; color: {{ $primary }}; font-size: 11px; font-weight: bold; padding: 5px 14px; border-radius: 16px; margin-bottom: 12px; }
    .footer { width: 100%; table-layout: fixed; border-collapse: collapse; margin-top: 12px; }
    .footer td { width: 33.33%; text-align: center; vertical-align: bottom; font-size: 10px; color: #475569; padding: 2px 4px; }
    .sig-img { max-height: 46px; max-width: 135px; width: auto; height: auto; display: block; margin: 0 auto 3px; }
    .stamp-img { max-height: 56px; max-width: 78px; width: auto; height: auto; display: inline-block; vertical-align: middle; margin-left: 6px; }
    .sig-line { border-top: 1px solid #94a3b8; width: 160px; margin: 4px auto 6px; }
    .verify { background: #F8FAFC; border: 1px solid #CBD5E1; padding: 6px 8px; font-size: 8.5px; color: #334155; text-align: center; }
    .qr { width: 72px; height: 72px; display: inline-block; vertical-align: middle; }
    .code { font-family: monospace; font-size: 9.5px; font-weight: bold; color: {{ $primary }}; }
  </style>
</head>
<body>
  <div class="frame">
    <div class="inner">
      @if(!empty($logoDataUri))<img src="{{ $logoDataUri }}" class="logo" alt="Logo" />@endif
      <div class="brand">{{ $brand->brand_name ?? 'AfterSchola' }} Indonesia</div>
      <div class="title">{{ $template->title ?? 'SERTIFIKAT PENCAPAIAN' }}</div>
      <div class="sub">{{ $template->subtitle ?? 'Diberikan dengan bangga kepada:' }}</div>
      <div class="student">{{ $evaluation->enrollment->student->name }}</div>
      <div class="desc">{{ $renderedBody ?? '' }}</div>
      @if($masteryPct !== null)<div class="pill">Capaian Kompetensi: {{ $masteryPct }}%</div>@endif
      <table class="footer">
        <tr>
          <td>
            @if(!empty($sig1DataUri))<img src="{{ $sig1DataUri }}" class="sig-img" alt="TTD 1" />@else<div style="height:36px;"></div>@endif
            <div class="sig-line"></div>
            <strong>{{ $template->signatory_1_name ?? ($evaluation->evaluator?->name ?? 'Pengajar AfterSchola') }}</strong><br />
            {{ $template->signatory_1_role ?? 'Trainer Pembimbing' }}
          </td>
          <td>
            <div class="verify">
              <div>
                @if(($template->show_qr ?? true) && !empty($qrDataUri))<img src="{{ $qrDataUri }}" alt="QR" class="qr" />@endif
                @if(($template->show_stamp ?? true) && !empty($stampDataUri))<img src="{{ $stampDataUri }}" alt="Stempel" class="stamp-img" />@endif
              </div>
              <strong>Verifikasi Keaslian Digital</strong><br />
              <span class="code">{{ $report->certificate_code }}</span>
            </div>
          </td>
          <td>
            @if(!empty($sig2DataUri))<img src="{{ $sig2DataUri }}" class="sig-img" alt="TTD 2" />@else<div style="height:36px;"></div>@endif
            <div class="sig-line"></div>
            <strong>{{ $template->signatory_2_name ?? 'Koordinator Akademik' }}</strong><br />
            {{ $template->signatory_2_role ?? ($branch?->name ?? ($brand->brand_name ?? 'AfterSchola')) }} • {{ $report->sent_at?->format('d/m/Y') }}
          </td>
        </tr>
      </table>
    </div>
  </div>
</body>
</html>
