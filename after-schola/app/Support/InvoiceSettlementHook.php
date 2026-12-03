<?php

namespace App\Support;

use App\Models\Enrollment;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Centralized post-settlement hook invoked whenever an invoice transitions from unpaid -> paid
 * (Midtrans Webhook, Midtrans Direct Sync, Voucher 100%, or Finance Manual Confirmation).
 *
 * C-04: Automatically adds sessions_quota & resets quota_alerted_at when a renewal invoice is paid.
 */
class InvoiceSettlementHook
{
    public static function onInvoicePaid(Invoice $invoice): void
    {
        $invoice->loadMissing('registration.program', 'registration.lead.parent');
        $registration = $invoice->registration;
        if (! $registration || $registration->type !== 'perpanjangan' || ! $registration->student_id) {
            return;
        }

        $addedQuota = (int) ($registration->program?->sessions_quota ?: OperationalPolicy::defaultSessionsQuota());
        if ($addedQuota <= 0) {
            return;
        }

        $updatedEnrollment = DB::transaction(function () use ($registration, $addedQuota) {
            $enrollment = Enrollment::lockForUpdate()
                ->where('student_id', $registration->student_id)
                ->where('status', 'aktif')
                ->whereHas('classGroup', fn ($q) => $q->where('program_id', $registration->program_id))
                ->latest('id')
                ->first();

            if (! $enrollment) {
                $enrollment = Enrollment::lockForUpdate()
                    ->where('student_id', $registration->student_id)
                    ->where('status', 'aktif')
                    ->latest('id')
                    ->first();
            }

            if (! $enrollment) {
                return null;
            }

            $currentQuota = (int) ($enrollment->sessions_quota ?? $registration->program?->sessions_quota ?? OperationalPolicy::defaultSessionsQuota());
            $enrollment->update([
                'sessions_quota' => $currentQuota + $addedQuota,
                'quota_alerted_at' => null,
            ]);

            return $enrollment->fresh();
        });

        if (! $updatedEnrollment) {
            return;
        }

        $parent = $registration->lead?->parent;
        $studentName = $registration->student_name ?: 'Ananda';
        $msg = "Perpanjangan paket {$studentName} lunas! Kuota pertemuan otomatis bertambah +{$addedQuota} sesi (total {$updatedEnrollment->sessions_quota} sesi).";
        try {
            app(ParentNotifier::class)->notify($parent, 'renewal_quota_added', 'Kuota pertemuan bertambah', $msg, [
                'invoice_id' => $invoice->id,
                'enrollment_id' => $updatedEnrollment->id,
                'added_sessions' => $addedQuota,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
