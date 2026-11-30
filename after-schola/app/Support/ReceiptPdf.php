<?php

namespace App\Support;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\ValidationException;

/** Official Receipt PDF for paid invoices backed by BrandStudio (Global/Finance logo, signature & stamp). */
class ReceiptPdf
{
    public function download(Invoice $invoice)
    {
        if ($invoice->status !== 'paid') {
            throw ValidationException::withMessages(['status' => ['Kuitansi hanya tersedia untuk invoice yang sudah lunas.']]);
        }

        $invoice->load('registration.program', 'registration.branch');

        return Pdf::loadView('exports.receipt', [
            'invoice' => $invoice,
            'registration' => $invoice->registration,
            'branch' => $invoice->registration->branch,
            'payment' => $invoice->payments()->where('status', 'confirmed')->latest('id')->first(),
            'refundPolicy' => OperationalPolicy::current()->refund_policy_summary,
        ] + BrandStudio::pdfContext('receipt'))->setPaper('a5', 'landscape')
            ->download('kuitansi-'.str_replace('/', '-', $invoice->number).'.pdf');
    }
}
