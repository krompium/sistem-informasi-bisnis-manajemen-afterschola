<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <title>Slip Gaji {{ $item->employee_code }} - {{ $run->period_month }}</title>
  <style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; margin: 20px; }
    .header { border-bottom: 2px solid #0B2A5B; padding-bottom: 10px; margin-bottom: 14px; }
    .brand { font-size: 18px; font-weight: bold; color: #0B2A5B; }
    .sub { font-size: 10px; color: #475569; }
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .meta td { padding: 3px 6px; vertical-align: top; }
    .grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .grid th { background: #0B2A5B; color: #ffffff; text-align: left; padding: 6px 8px; font-size: 10px; }
    .grid td { border-bottom: 1px solid #e2e8f0; padding: 5px 8px; }
    .num { text-align: right; white-space: nowrap; }
    .total-row td { font-weight: bold; background: #f1f5f9; border-top: 1px solid #94a3b8; }
    .thp { background: #0B2A5B; color: #ffffff; padding: 10px 12px; margin-top: 8px; }
    .thp-label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; }
    .thp-value { font-size: 16px; font-weight: bold; margin-top: 2px; }
    .foot { margin-top: 16px; font-size: 9px; color: #64748b; }
  </style>
</head>
<body>
  <div class="header">
    <div class="brand">AFTER SCHOLA — SLIP GAJI &amp; HONOR</div>
    <div class="sub">Periode {{ $run->period_month }} ({{ $run->period_start->format("d/m/Y") }} – {{ $run->period_end->format("d/m/Y") }}) • Status: {{ strtoupper($run->status) }}</div>
  </div>

  <table class="meta">
    <tr>
      <td style="width:50%">
        <strong>Nama:</strong> {{ $item->employee_name }}<br />
        <strong>NIP:</strong> {{ $item->employee_code }}<br />
        <strong>Cabang:</strong> {{ $item->branch?->name ?? "-" }}
      </td>
      <td style="width:50%">
        <strong>Status Kerja:</strong> {{ strtoupper($item->employment_type) }}<br />
        <strong>PTKP / Pajak:</strong> {{ $item->ptkp_status }} ({{ $item->ter_category }} {{ number_format($item->ter_rate_percent, 2) }}%)<br />
        <strong>Rekening:</strong> {{ $item->bank_name ?? "-" }} {{ $item->bank_account_number ?? "" }}
      </td>
    </tr>
  </table>

  <table class="grid">
    <thead>
      <tr><th style="width:65%">Komponen Penerimaan</th><th class="num" style="width:35%">Nominal (Rp)</th></tr>
    </thead>
    <tbody>
      <tr><td>Gaji Pokok</td><td class="num">{{ number_format($item->base_salary, 0, ",", ".") }}</td></tr>
      <tr><td>Tunjangan Tetap</td><td class="num">{{ number_format($item->fixed_allowance, 0, ",", ".") }}</td></tr>
      <tr><td>Tunjangan Tidak Tetap (Transport &amp; Makan)</td><td class="num">{{ number_format($item->variable_allowance, 0, ",", ".") }}</td></tr>
      <tr><td>Honor Mengajar ({{ $item->sessions_utama }} utama, {{ $item->sessions_asisten }} asisten, {{ $item->sessions_pengganti }} pengganti)</td><td class="num">{{ number_format($item->teaching_honor, 0, ",", ".") }}</td></tr>
      <tr><td>Upah Lembur ({{ round($item->overtime_minutes / 60, 2) }} jam)</td><td class="num">{{ number_format($item->overtime_pay, 0, ",", ".") }}</td></tr>
      <tr><td>Bonus / Insentif</td><td class="num">{{ number_format($item->bonus_amount, 0, ",", ".") }}</td></tr>
      <tr><td>Reimbursement Disetujui (Bebas Pajak)</td><td class="num">{{ number_format($item->reimbursement_total, 0, ",", ".") }}</td></tr>
      <tr class="total-row"><td>Total Penerimaan Bruto</td><td class="num">Rp {{ number_format($item->gross_income, 0, ",", ".") }}</td></tr>
    </tbody>
  </table>

  <table class="grid">
    <thead>
      <tr><th style="width:65%">Komponen Potongan</th><th class="num" style="width:35%">Nominal (Rp)</th></tr>
    </thead>
    <tbody>
      <tr><td>BPJS Kesehatan Karyawan (1%)</td><td class="num">{{ number_format($item->bpjs_kesehatan_employee, 0, ",", ".") }}</td></tr>
      <tr><td>BPJS Ketenagakerjaan JHT Karyawan (2%)</td><td class="num">{{ number_format($item->bpjs_jht_employee, 0, ",", ".") }}</td></tr>
      <tr><td>BPJS Ketenagakerjaan JP Karyawan (1%)</td><td class="num">{{ number_format($item->bpjs_jp_employee, 0, ",", ".") }}</td></tr>
      <tr><td>PPh 21 ({{ $item->ter_category }} • Bruto Pajak Rp {{ number_format($item->taxable_gross, 0, ",", ".") }})</td><td class="num">{{ number_format($item->pph21_amount, 0, ",", ".") }}</td></tr>
      <tr><td>Potongan Lainnya</td><td class="num">{{ number_format($item->other_deductions, 0, ",", ".") }}</td></tr>
      <tr class="total-row"><td>Total Potongan</td><td class="num">Rp {{ number_format($item->total_deductions, 0, ",", ".") }}</td></tr>
    </tbody>
  </table>

  <div class="thp">
    <div class="thp-label">Take Home Pay (Diterima Bersih)</div>
    <div class="thp-value">Rp {{ number_format($item->net_salary, 0, ",", ".") }}</div>
  </div>

  <div class="foot">
    Kontribusi Perusahaan (non-potongan): BPJS Kesehatan Rp {{ number_format($item->bpjs_kesehatan_company, 0, ",", ".") }} •
    JHT Rp {{ number_format($item->bpjs_jht_company, 0, ",", ".") }} •
    JP Rp {{ number_format($item->bpjs_jp_company, 0, ",", ".") }} •
    JKK Rp {{ number_format($item->bpjs_jkk_company, 0, ",", ".") }} •
    JKM Rp {{ number_format($item->bpjs_jkm_company, 0, ",", ".") }}.<br />
    Kehadiran staf periode ini: {{ $item->work_days_present }} hari hadir ({{ $item->late_days }} hari terlambat).
    Dokumen ini diterbitkan otomatis oleh Sistem Payroll After Schola (rahasia).
  </div>
</body>
</html>
