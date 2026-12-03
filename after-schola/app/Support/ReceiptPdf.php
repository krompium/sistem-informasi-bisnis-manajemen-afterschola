<?php

namespace App\Support;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\ValidationException;

/** Official Receipt / Credit Note PDF for paid and refunded invoices backed by BrandStudio. */
class ReceiptPdf
{
    public function download(Invoice $invoice)
    {
        if (! in_array($invoice->status, ['paid', 'refunded'], true)) {
            throw ValidationException::withMessages(['status' => ['Kuitansi hanya tersedia untuk invoice yang sudah lunas atau di-refund.']]);
        }

        $invoice->load('registration.program', 'registration.branch', 'refunds');
        $prefix = $invoice->status === 'refunded' ? 'credit-note-' : 'kuitansi-';

        return Pdf::loadView('exports.receipt', [
            'invoice' => $invoice,
            'registration' => $invoice->registration,
            'branch' => $invoice->registration->branch,
            'payment' => $invoice->payments()->where('status', 'confirmed')->latest('id')->first(),
            'refundPolicy' => OperationalPolicy::current()->refund_policy_summary,
        ] + BrandStudio::pdfContext('receipt'))->setPaper('a5', 'landscape')
            ->download($prefix.str_replace('/', '-', $invoice->number).'.pdf');
    }
}
