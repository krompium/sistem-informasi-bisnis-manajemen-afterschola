<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\InvoiceRefund;
use App\Support\AuditLogger;
use App\Support\OperationalPolicy;
use App\Support\ParentNotifier;
use App\Support\QontakWhatsAppService;
use App\Support\ReceiptPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modul 5 (Invoice): list, detail, void, full/partial refund (Credit Note), and official Receipt PDF.
 */
class InvoiceController extends Controller
{
    private const WITH = ['registration.program', 'payments', 'refunds'];

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'in:unpaid,paid,void,refunded'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Invoice::visibleTo($request->user())->with(self::WITH);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('q')) {
            $q = '%'.$request->string('q').'%';
            $query->where(fn ($w) => $w
                ->where('number', 'like', $q)
                ->orWhereHas('registration', fn ($r) => $r->where('student_name', 'like', $q)->orWhere('parent_name', 'like', $q)));
        }

        return InvoiceResource::collection(
            $query->orderByDesc('issued_at')->orderByDesc('id')->paginate($request->integer('per_page', 25))
        )->additional([
            'meta' => [
                'allow_partial_refund' => OperationalPolicy::allowPartialRefund(),
            ],
        ]);
    }

    public function show(Invoice $invoice)
    {
        $this->authorize('view', $invoice);

        return new InvoiceResource($invoice->load(self::WITH));
    }

    public function void(Request $request, Invoice $invoice)
    {
        $this->authorize('view', $invoice);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if ($invoice->status !== 'unpaid') {
            throw ValidationException::withMessages([
                'status' => ['Hanya invoice yang belum lunas yang dapat dibatalkan.'],
            ]);
        }
        if ($invoice->payments()->whereIn('status', ['pending', 'confirmed'])->exists()) {
            throw ValidationException::withMessages([
                'invoice' => ['Tolak dulu pembayaran yang menunggu konfirmasi sebelum membatalkan invoice.'],
            ]);
        }

        DB::transaction(function () use ($invoice, $data) {
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);
            // MF-21: Return voucher quota when an unpaid invoice is voided.
            if ($locked->voucher_id) {
                $v = \App\Models\Voucher::lockForUpdate()->find($locked->voucher_id);
                if ($v && $v->used_count > 0) {
                    $v->decrement('used_count');
                }
            }
            $locked->update(['status' => 'void', 'void_reason' => $data['reason']]);
            $locked->registration->update([
                'status' => 'menunggu_verifikasi',
                'verified_by' => null,
                'verified_at' => null,
            ]);
        });

        AuditLogger::record($request, 'invoice.voided', 'Invoice', $invoice->id, "Membatalkan invoice {$invoice->number}: {$data['reason']}", $invoice->registration?->branch_id);

        return new InvoiceResource($invoice->fresh(self::WITH));
    }

    /** Process full or partial refund (Credit Note) on a paid invoice, respecting OperationalPolicy. */
    public function refund(Request $request, Invoice $invoice, ParentNotifier $notifier, QontakWhatsAppService $whatsapp)
    {
        $this->authorize('view', $invoice);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1000'],
            'method' => ['required', Rule::in(InvoiceRefund::METHODS)],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if ($invoice->status !== 'paid') {
            throw ValidationException::withMessages(['status' => ['Hanya invoice berstatus Lunas yang dapat di-refund.']]);
        }

        $refund = DB::transaction(function () use ($invoice, $data, $request) {
            $locked = Invoice::lockForUpdate()->with('registration.lead.parent')->findOrFail($invoice->id);
            $maxRefundable = round((float) $locked->amount - (float) $locked->refunded_amount, 2);

            if ((float) $data['amount'] > $maxRefundable + 0.01) {
                throw ValidationException::withMessages([
                    'amount' => ['Nominal refund melebihi sisa nominal lunas (Rp '.number_format($maxRefundable, 0, ',', '.').').'],
                ]);
            }

            if (! OperationalPolicy::allowPartialRefund() && abs((float) $data['amount'] - $maxRefundable) > 0.01) {
                throw ValidationException::withMessages([
                    'amount' => ['Kebijakan lembaga mewajibkan pengembalian dana penuh sebesar Rp '.number_format($maxRefundable, 0, ',', '.').'.'],
                ]);
            }

            $refund = InvoiceRefund::create([
                'invoice_id' => $locked->id,
                'branch_id' => $locked->registration?->branch_id,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'reference_no' => $data['reference_no'] ?? null,
                'reason' => $data['reason'],
                'processed_by' => $request->user()->id,
                'refunded_at' => now(),
            ]);

            $newRefunded = round((float) $locked->refunded_amount + (float) $data['amount'], 2);
            $updates = ['refunded_amount' => $newRefunded, 'refunded_at' => now()];
            if ($newRefunded >= (float) $locked->amount - 0.01) {
                $updates['status'] = 'refunded';
            }
            $locked->update($updates);

            // C-03 & MF-43: Full 100% refund releases active enrollment & revokes Student Portal tokens if no other active class.
            if (($updates['status'] ?? null) === 'refunded' && $request->boolean('release_enrollment', true)) {
                $reg = $locked->registration;
                if ($reg?->student_id) {
                    \App\Models\Enrollment::where('student_id', $reg->student_id)
                        ->where('status', 'aktif')
                        ->whereHas('classGroup', fn ($q) => $q->where('program_id', $reg->program_id)->where('branch_id', $reg->branch_id))
                        ->update(['status' => 'selesai']);

                    $stillActive = \App\Models\Enrollment::where('student_id', $reg->student_id)->where('status', 'aktif')->exists();
                    if (! $stillActive) {
                        \App\Models\Student::whereKey($reg->student_id)->update(['pin_enabled' => false]);
                        DB::table('student_portal_tokens')->where('student_id', $reg->student_id)->delete();
                    }
                }
            }

            return $refund;
        });

        $amountFmt = 'Rp '.number_format((float) $refund->amount, 0, ',', '.');
        AuditLogger::record($request, 'invoice.refunded', 'Invoice', $invoice->id, "Memproses refund {$invoice->number} sebesar {$amountFmt} ({$data['method']}): {$data['reason']}", $invoice->registration?->branch_id);

        $reg = $invoice->registration;
        $parent = $reg?->lead?->parent;
        $msg = "Pengembalian dana (refund) invoice {$invoice->number} sebesar {$amountFmt} telah diproses ({$data['reason']}).";
        $notifier->notify($parent, 'invoice_refunded', 'Pengembalian dana diproses', $msg, ['invoice_id' => $invoice->id]);
        $phone = $reg?->parent_phone ?: $parent?->phone;
        if ($phone) {
            $whatsapp->send($phone, $reg?->parent_name ?? 'Orang Tua', 'invoice_refunded', $msg, $reg?->branch_id, $parent);
        }

        return (new InvoiceResource($invoice->fresh(self::WITH)))->additional(['refund' => $refund]);
    }

    public function receipt(Invoice $invoice, ReceiptPdf $receipt)
    {
        $this->authorize('view', $invoice);

        return $receipt->download($invoice);
    }
}
