<?php

namespace App\Console\Commands;

use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\MakeupClassCredit;
use App\Models\PaymentBundle;
use App\Models\PaymentGatewayTransaction;
use App\Support\ParentNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Automated daily platform maintenance (scheduled at 07:30 WIB):
 * 1. MF-37: Expire overdue available Make-Up Class Credits.
 * 2. C-08: Expire overdue pending Midtrans transactions & release their PaymentBundles.
 * 3. G-02: Send idempotent H-1 class reminders to parents of active students scheduled tomorrow.
 */
class RunDailyMaintenance extends Command
{
    protected $signature = 'afterschola:daily-maintenance';

    protected $description = 'Expire overdue Make-Up credits & Midtrans pending transactions, and send H-1 class reminders.';

    public function handle(ParentNotifier $notifier): int
    {
        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $today = now($tz)->toDateString();
        $tomorrow = now($tz)->addDay()->toDateString();

        // 1. MF-37: Expire overdue Make-Up credits
        $expiredCredits = MakeupClassCredit::where('status', 'available')
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<', $today)
            ->update(['status' => 'expired']);

        // 2. C-08: Expire overdue pending gateway transactions & unlock invoices
        $staleTxs = PaymentGatewayTransaction::where('transaction_status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get();

        $expiredTxs = 0;
        foreach ($staleTxs as $tx) {
            DB::transaction(function () use ($tx) {
                $tx->update(['transaction_status' => 'expire']);
                if ($tx->payment_bundle_id) {
                    PaymentBundle::whereKey($tx->payment_bundle_id)->where('status', 'pending')->update(['status' => 'expired']);
                    Invoice::where('payment_bundle_id', $tx->payment_bundle_id)->where('status', 'unpaid')->update(['payment_bundle_id' => null]);
                }
            });
            $expiredTxs++;
        }

        // 3. G-02: Idempotent H-1 class reminders for tomorrow's sessions
        $tomorrowSessions = ClassSession::whereNotNull('class_group_id')
            ->whereDate('date', $tomorrow)
            ->with(['classGroup.program:id,name', 'classGroup.branch:id,name', 'trainer:id,name'])
            ->get();

        $remindersSent = 0;
        foreach ($tomorrowSessions as $session) {
            $enrollments = Enrollment::where('class_group_id', $session->class_group_id)
                ->where('status', 'aktif')
                ->with('student.parent')
                ->get();

            foreach ($enrollments as $enroll) {
                $parent = $enroll->student?->parent;
                if (! $parent) {
                    continue;
                }
                $alreadySent = $parent->notifications()
                    ->whereDate('created_at', today())
                    ->where('data', 'like', '%"kind":"class_reminder_h1"%')
                    ->where('data', 'like', '%"class_session_id":'.$session->id.'%')
                    ->exists();
                if ($alreadySent) {
                    continue;
                }

                $time = substr((string) $session->start_time, 0, 5);
                $className = $session->classGroup?->name ?? 'Kelas';
                $modeText = $session->mode === 'online' ? 'Online' : ($session->classGroup?->branch?->name ?? 'Cabang');
                $msg = "Pengingat besok ({$tomorrow} pukul {$time} WIB): {$enroll->student->name} dijadwalkan mengikuti {$className} Pertemuan #{$session->meeting_no} ({$modeText}).";

                try {
                    $notifier->notify($parent, 'class_reminder_h1', 'Pengingat jadwal kelas besok', $msg, [
                        'class_session_id' => $session->id,
                        'student_id' => $enroll->student_id,
                    ]);
                    $remindersSent++;
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        $this->info("Maintenance complete: expired_credits={$expiredCredits}, expired_txs={$expiredTxs}, h1_reminders={$remindersSent}");

        return self::SUCCESS;
    }
}
