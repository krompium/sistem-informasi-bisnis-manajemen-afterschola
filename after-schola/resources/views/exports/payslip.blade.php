<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <title>Slip Gaji {{ $item->employee_code }} - {{ $run->period_month }}</title>
  @php($primary = $brand->primary_color ?? '#0B2A5B')
  <style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1e293b; margin: 18px; }
    .header { border-bottom: 2px solid {{ $primary }}; padding-bottom: 10px; margin-bottom: 12px; }
    .logo { max-height: 38px; max-width: 120px; width: auto; margin-bottom: 4px; }
    .brand { font-size: 16px; font-weight: bold; color: {{ $primary }}; }
    .sub { font-size: 9.5px; color: #475569; }
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    .meta td { padding: 3px 6px; vertical-align: top; }
    .grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    .grid th { background: {{ $primary }}; color: #ffffff; text-align: left; padding: 5px 8px; font-size: 9.5px; }
    .grid td { border-bottom: 1px solid #e2e8f0; padding: 4.5px 8px; }
    .num { text-align: right; white-space: nowrap; }
    .total-row td { font-weight: bold; background: #f1f5f9; border-top: 1px solid #94a3b8; }
    .thp { background: {{ $primary }}; color: #ffffff; padding: 9px 12px; margin-top: 6px; }
    .thp-label { font-size: 9.5px; text-transform: uppercase; letter-spacing: 0.5px; }
    .thp-value { font-size: 15px; font-weight: bold; margin-top: 2px; }
    .sig-tbl { width: 100%; table-layout: fixed; border-collapse: collapse; margin-top: 16px; page-break-inside: avoid; }
    .sig-tbl td { vertical-align: bottom; padding: 2px 4px; }
    .sig-img { max-height: 46px; max-width: 130px; width: auto; height: auto; display: block; margin: 0 auto 3px; }
    .stamp-img { max-height: 58px; max-width: 84px; width: auto; height: auto; display: block; margin: 0 auto; }
    .foot { font-size: 8.5px; color: #64748b; line-height: 1.4; }
  </style>
</head>
<body>
  <div class="header">
    @if(!empty($logoDataUri))<img src="{{ $logoDataUri }}" class="logo" alt="Logo" />@endif
    <div class="brand">{{ strtoupper($brand->brand_name ?? 'AFTERSCHOLA') }} — {{ $template->title ?? 'SLIP GAJI & HONOR' }}</div>
    @if(!empty($template->subtitle))<div class="sub">{{ $template->subtitle }}</div>@endif
    <div class="sub">Periode {{ $run->period_month }} ({{ $run->period_start->format('d/m/Y') }} – {{ $run->period_end->format('d/m/Y') }}) • Status: {{ strtoupper($run->status) }}</div>
  </div>

  <table class="meta">
    <tr>
      <td style="width:50%">
        <strong>Nama:</strong> {{ $item->employee_name }}<br />
        <strong>NIP:</strong> {{ $item->employee_code }}<br />
        <strong>Cabang:</strong> {{ $item->branch?->name ?? '-' }}
      </td>
      <td style="width:50%">
        <strong>Status Kerja:</strong> {{ strtoupper($item->employment_type) }}<br />
        <strong>PTKP / Pajak:</strong> {{ $item->ptkp_status }} ({{ $item->ter_category }} {{ number_format($item->ter_rate_percent, 2) }}%)<br />
        <strong>Rekening:</strong> {{ $item->bank_name ?? '-' }} {{ $item->bank_account_number ?? '' }}
      </td>
    </tr>
  </table>

  <table class="grid">
    <thead><tr><th style="width:65%">Komponen Penerimaan</th><th class="num" style="width:35%">Nominal (Rp)</th></tr></thead>
    <tbody>
      <tr><td>Gaji Pokok</td><td class="num">{{ number_format($item->base_salary, 0, ',', '.') }}</td></tr>
      <tr><td>Tunjangan Tetap</td><td class="num">{{ number_format($item->fixed_allowance, 0, ',', '.') }}</td></tr>
      <tr><td>Tunjangan Tidak Tetap (Transport &amp; Makan)</td><td class="num">{{ number_format($item->variable_allowance, 0, ',', '.') }}</td></tr>
      <tr><td>Honor Mengajar ({{ $item->sessions_utama }} utama, {{ $item->sessions_asisten }} asisten, {{ $item->sessions_pengganti }} pengganti)</td><td class="num">{{ number_format($item->teaching_honor, 0, ',', '.') }}</td></tr>
      <tr><td>Upah Lembur ({{ round($item->overtime_minutes / 60, 2) }} jam)</td><td class="num">{{ number_format($item->overtime_pay, 0, ',', '.') }}</td></tr>
      <tr><td>Bonus / THR</td><td class="num">{{ number_format($item->bonus_amount, 0, ',', '.') }}</td></tr>
      <tr><td>Reimbursement Disetujui (Bebas Pajak)</td><td class="num">{{ number_format($item->reimbursement_total, 0, ',', '.') }}</td></tr>
      <tr class="total-row"><td>Total Penerimaan Bruto</td><td class="num">Rp {{ number_format($item->gross_income, 0, ',', '.') }}</td></tr>
    </tbody>
  </table>

  <table class="grid">
    <thead><tr><th style="width:65%">Komponen Potongan</th><th class="num" style="width:35%">Nominal (Rp)</th></tr></thead>
    <tbody>
      <tr><td>BPJS Kesehatan Karyawan (1%)</td><td class="num">{{ number_format($item->bpjs_kesehatan_employee, 0, ',', '.') }}</td></tr>
      <tr><td>BPJS Ketenagakerjaan JHT Karyawan (2%)</td><td class="num">{{ number_format($item->bpjs_jht_employee, 0, ',', '.') }}</td></tr>
      <tr><td>BPJS Ketenagakerjaan JP Karyawan (1%)</td><td class="num">{{ number_format($item->bpjs_jp_employee, 0, ',', '.') }}</td></tr>
      <tr><td>PPh 21 ({{ $item->ter_category }} • Bruto Pajak Rp {{ number_format($item->taxable_gross, 0, ',', '.') }})</td><td class="num">{{ number_format($item->pph21_amount, 0, ',', '.') }}</td></tr>
      <tr><td>Potongan Lainnya / Unpaid Leave</td><td class="num">{{ number_format($item->other_deductions, 0, ',', '.') }}</td></tr>
      <tr class="total-row"><td>Total Potongan</td><td class="num">Rp {{ number_format($item->total_deductions, 0, ',', '.') }}</td></tr>
    </tbody>
  </table>

  <div class="thp">
    <div class="thp-label">Take Home Pay (Diterima Bersih)</div>
    <div class="thp-value">Rp {{ number_format($item->net_salary, 0, ',', '.') }}</div>
  </div>

  <table class="sig-tbl">
    <tr>
      <td style="width:58%;" class="foot">
        Kontribusi Perusahaan: BPJS Kes Rp {{ number_format($item->bpjs_kesehatan_company, 0, ',', '.') }} •
        JHT Rp {{ number_format($item->bpjs_jht_company, 0, ',', '.') }} •
        JP Rp {{ number_format($item->bpjs_jp_company, 0, ',', '.') }} •
        JKK Rp {{ number_format($item->bpjs_jkk_company, 0, ',', '.') }} •
        JKM Rp {{ number_format($item->bpjs_jkm_company, 0, ',', '.') }}.<br />
        {{ $template->footer_note ?? 'Dokumen ini diterbitkan otomatis oleh Sistem Payroll AfterSchola (rahasia).' }}
      </td>
      <td style="width:16%; text-align:center;">
        @if(($template->show_stamp ?? true) && !empty($stampDataUri))<img src="{{ $stampDataUri }}" class="stamp-img" alt="Stempel" />@endif
      </td>
      <td style="width:26%; text-align:center; font-size:9px;">
        @if(!empty($sig1DataUri))<img src="{{ $sig1DataUri }}" class="sig-img" alt="TTD HR" />@else<div style="height:36px;"></div>@endif
        <div style="border-top:1px solid #94a3b8; margin:3px 6px;"></div>
        <strong>{{ $template->signatory_1_name ?? 'HR & Payroll Manager' }}</strong><br />{{ $template->signatory_1_role ?? 'Human Resources' }}
      </td>
    </tr>
  </table>
</body>
</html>
