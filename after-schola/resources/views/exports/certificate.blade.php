<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <title>Sertifikat {{ $evaluation->enrollment->student->name }}</title>
  <style>
    @page { margin: 18px; }
    body { font-family: DejaVu Sans, sans-serif; color: #0B2A5B; margin: 0; padding: 0; }
    .frame { border: 8px solid #0B2A5B; padding: 24px 34px; min-height: 495px; background: #ffffff; }
    .inner { border: 2px solid #F8B21B; padding: 24px 30px; text-align: center; }
    .brand { font-size: 14px; font-weight: bold; letter-spacing: 3px; color: #1D4ED8; text-transform: uppercase; }
    .title { font-size: 30px; font-weight: bold; color: #0B2A5B; margin: 8px 0 4px; letter-spacing: 1px; }
    .sub { font-size: 12px; color: #475569; margin-bottom: 14px; }
    .student { font-size: 28px; font-weight: bold; color: #0B2A5B; border-bottom: 2px solid #F8B21B; display: inline-block; padding: 4px 28px 8px; margin: 6px 0 12px; }
    .desc { font-size: 13px; color: #334155; line-height: 1.55; max-width: 640px; margin: 0 auto 14px; }
    .pill { display: inline-block; background: #EFF6FF; border: 1px solid #BFDBFE; color: #1D4ED8; font-size: 11px; font-weight: bold; padding: 5px 14px; border-radius: 16px; margin-bottom: 14px; }
    .footer { width: 100%; border-collapse: collapse; margin-top: 14px; }
    .footer td { width: 33.3%; text-align: center; vertical-align: bottom; font-size: 10.5px; color: #475569; }
    .sig-line { border-top: 1px solid #94a3b8; width: 170px; margin: 44px auto 6px; }
    .verify { background: #F8FAFC; border: 1px solid #CBD5E1; padding: 6px 8px; font-size: 8.5px; color: #334155; text-align: center; }
    .qr { width: 78px; height: 78px; display: block; margin: 0 auto 4px; }
    .code { font-family: monospace; font-size: 9.5px; font-weight: bold; color: #0B2A5B; }
  </style>
</head>
<body>
  <div class="frame">
    <div class="inner">
      <div class="brand">After Schola Indonesia</div>
      <div class="title">SERTIFIKAT PENCAPAIAN</div>
      <div class="sub">Diberikan dengan bangga kepada:</div>
      <div class="student">{{ $evaluation->enrollment->student->name }}</div>
      <div class="desc">
        Atas penyelesaian dan pencapaian pembelajaran pada program <strong>{{ $program?->name ?? "Reguler" }}</strong>
        @if($level) tingkat <strong>{{ $level->name }}</strong> @endif
        ({{ $evaluation->enrollment->classGroup->name }}) periode <strong>{{ $evaluation->period }}</strong>
        di {{ $branch?->name ?? "After Schola" }}.
      </div>
      @if($masteryPct !== null)
        <div class="pill">Capaian Kompetensi: {{ $masteryPct }}%</div>
      @endif
      <table class="footer">
        <tr>
          <td>
            <div class="sig-line"></div>
            <strong>{{ $evaluation->evaluator?->name ?? "Pengajar After Schola" }}</strong><br />Trainer Pembimbing
          </td>
          <td>
            <div class="verify">
              @if(!empty($qrDataUri))
                <img src="{{ $qrDataUri }}" alt="QR Verifikasi Sertifikat" class="qr" />
              @endif
              <strong>Scan QR untuk Verifikasi</strong><br />
              <span class="code">{{ $report->certificate_code }}</span>
            </div>
          </td>
          <td>
            <div class="sig-line"></div>
            <strong>Koordinator Akademik</strong><br />{{ $branch?->name ?? "After Schola" }} • {{ $report->sent_at?->format("d/m/Y") }}
          </td>
        </tr>
      </table>
    </div>
  </div>
</body>
</html>
