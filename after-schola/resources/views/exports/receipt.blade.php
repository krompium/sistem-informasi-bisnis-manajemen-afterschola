<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    @php($primary = $brand->primary_color ?? '#0B2A5B')
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 10.5px; color: #182235; margin: 12px; }
        .kop { border-bottom: 2px solid {{ $primary }}; padding-bottom: 8px; margin-bottom: 12px; }
        .kop-tbl { width: 100%; border-collapse: collapse; }
        .logo { max-height: 38px; max-width: 110px; width: auto; }
        .brand { font-size: 16px; font-weight: bold; color: {{ $primary }}; }
        .sub { font-size: 9.5px; color: #475569; }
        .lunas-badge { display: inline-block; background: #059669; color: #fff; font-weight: bold; font-size: 11px; padding: 4px 12px; border-radius: 4px; }
        h2 { font-size: 13px; text-align: center; color: {{ $primary }}; margin: 0 0 2px; }
        .doc-sub { font-size: 9px; text-align: center; color: #64748b; margin: 0 0 10px; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows td { padding: 3.5px 4px; vertical-align: top; }
        table.rows td.label { width: 32%; color: #475569; }
        .amount-box { margin-top: 10px; padding: 8px 10px; border: 1.5px solid {{ $primary }}; background: #f8fafc; }
        .sig-tbl { width: 100%; table-layout: fixed; border-collapse: collapse; margin-top: 14px; }
        .sig-tbl td { vertical-align: bottom; padding: 2px 4px; }
        .sig-img { max-height: 46px; max-width: 125px; width: auto; height: auto; display: block; margin: 0 auto 3px; }
        .stamp-img { max-height: 56px; max-width: 82px; width: auto; height: auto; display: block; margin: 0 auto; }
        .muted { color: #64748b; font-size: 8.5px; margin-top: 6px; line-height: 1.35; }
    </style>
</head>
<body>
    <div class="kop">
        <table class="kop-tbl">
            <tr>
                <td>
                    @if(!empty($logoDataUri))<img src="{{ $logoDataUri }}" class="logo" alt="Logo" />@endif
                    <div class="brand">{{ $brand->brand_name ?? 'AfterSchola' }}</div>
                    <div class="sub">{{ $branch?->name ?? ($brand->office_address ?? '') }}</div>
                </td>
                <td style="text-align:right; vertical-align:top;">
                    @if(($invoice->status ?? 'paid') === 'refunded')
                        <span class="lunas-badge" style="background:#7C3AED;">DIKEMBALIKAN (REFUND)</span>
                    @elseif(($invoice->refunded_amount ?? 0) > 0)
                        <span class="lunas-badge" style="background:#D97706;">LUNAS (REFUND PARSIAL)</span>
                    @else
                        <span class="lunas-badge">LUNAS</span>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <h2>{{ $template->title ?? 'KUITANSI PEMBAYARAN' }}</h2>
    @if(!empty($template->subtitle))<div class="doc-sub">{{ $template->subtitle }}</div>@endif

    <table class="rows">
        <tr><td class="label">Nomor invoice</td><td><strong>{{ $invoice->number }}</strong></td></tr>
        <tr><td class="label">Telah diterima dari</td><td>{{ $registration->parent_name }}</td></tr>
        <tr><td class="label">Nama siswa</td><td>{{ $registration->student_name }}</td></tr>
        <tr><td class="label">Program</td><td>{{ $registration->program?->name ?? '-' }}</td></tr>
        <tr><td class="label">Metode pembayaran</td><td>{{ $payment?->method ?? 'Transfer' }}</td></tr>
        <tr><td class="label">Tanggal lunas</td><td>{{ $invoice->paid_at?->timezone(config('app.display_timezone'))->format('d/m/Y') }}</td></tr>
    </table>

    <div class="amount-box">
        @if(($invoice->discount_amount ?? 0) > 0)
            <div style="font-size:9.5px; color:#475569;">Subtotal: Rp {{ number_format((float) ($invoice->subtotal ?? $invoice->amount), 0, ',', '.') }} • Diskon ({{ $invoice->voucher_code }}): -Rp {{ number_format((float) $invoice->discount_amount, 0, ',', '.') }}</div>
        @endif
        <div style="font-size:13.5px; font-weight:bold; color:{{ $primary }};">Total Dibayar: Rp {{ number_format((float) $invoice->amount, 0, ',', '.') }}</div>
        @if(($invoice->refunded_amount ?? 0) > 0)
            <div style="font-size:10px; color:#7C3AED; margin-top:3px;"><strong>Pengembalian Dana (Credit Note):</strong> -Rp {{ number_format((float) $invoice->refunded_amount, 0, ',', '.') }} • <strong>Nominal Bersih:</strong> Rp {{ number_format(max(0, (float) $invoice->amount - (float) $invoice->refunded_amount), 0, ',', '.') }}</div>
        @endif
    </div>

    <table class="sig-tbl">
        <tr>
            <td style="width:58%;">
                <div class="muted">{{ $template->footer_note ?? 'Kuitansi ini sah sebagai bukti pembayaran resmi.' }}</div>
                @if(!empty($refundPolicy))<div class="muted">{{ $refundPolicy }}</div>@endif
            </td>
            <td style="width:16%; text-align:center;">
                @if(($template->show_stamp ?? true) && !empty($stampDataUri))<img src="{{ $stampDataUri }}" class="stamp-img" alt="Stempel" />@endif
            </td>
            <td style="width:26%; text-align:center; font-size:9px;">
                @if(!empty($sig1DataUri))<img src="{{ $sig1DataUri }}" class="sig-img" alt="TTD" />@else<div style="height:36px;"></div>@endif
                <div style="border-top:1px solid #94a3b8; margin:3px 6px;"></div>
                <strong>{{ $template->signatory_1_name ?? 'Tim Keuangan' }}</strong><br />{{ $template->signatory_1_role ?? 'Finance' }}
            </td>
        </tr>
    </table>
</body>
</html>
