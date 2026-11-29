<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\PaymentSetting;
use App\Models\Program;
use App\Models\Registration;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan invoice unpaid untuk sebuah registrasi (BR-06): nominal = harga program saat terbit (snapshot),
 * jatuh tempo = default Management, nomor unik per cabang dan bulan.
 * Dipakai verifikasi pendaftaran dan perpanjangan. Panggil di dalam transaksi pemanggil (nomor memakai lockForUpdate).
 */
class InvoiceIssuer
{
    public function issue(Registration $registration, Program $program): Invoice
    {
        if ($registration->invoices()->where('status', 'unpaid')->exists()) {
            throw ValidationException::withMessages([
                'invoice' => ['Pendaftaran ini sudah memiliki invoice aktif yang belum lunas.'],
            ]);
        }

        return Invoice::create([
            'registration_id' => $registration->id,
            'number' => Invoice::nextNumber($registration->branch?->code),
            'subtotal' => $program->price,
            'discount_amount' => 0,
            'amount' => $program->price,
            'due_date' => now()->addDays(PaymentSetting::current()->due_days)->toDateString(),
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
    }
}
