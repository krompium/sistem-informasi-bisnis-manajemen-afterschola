<?php

namespace App\Support;

use App\Models\TrialSlot;
use App\Models\TrialWaitlist;
use Illuminate\Support\Facades\Schema;

/**
 * Automated notifications for Trial Waitlist seat openings (B-11) & Trial Slot schedule changes (MF-15).
 */
class TrialWaitlistNotifier
{
    /** Notify waiting waitlist entries when a new slot opens or a seat is released by cancel/reschedule. */
    public static function notifyForSlot(TrialSlot $slot): int
    {
        if (! Schema::hasTable('trial_waitlists') || ! $slot->is_open || ! $slot->starts_at?->isFuture()) {
            return 0;
        }

        $slot->loadMissing('program:id,name', 'branch:id,name', 'trainer:id,name');
        $booked = $slot->leads()->count();
        if ($booked >= $slot->capacity) {
            return 0;
        }

        $waiting = TrialWaitlist::query()
            ->where('status', 'waiting')
            ->where('program_id', $slot->program_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $slot->branch_id))
            ->oldest('id')
            ->limit(15)
            ->get();

        if ($waiting->isEmpty()) {
            return 0;
        }

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $when = $slot->starts_at->copy()->setTimezone($tz)->format('d/m/Y H:i');
        $progName = $slot->program?->name ?? 'Program After Schola';
        $branchName = $slot->branch?->name ?? 'Cabang';
        $trainerStr = $slot->trainer?->name ? ' bersama Kak '.$slot->trainer->name : '';
        $link = rtrim((string) config('app.frontend_url'), '/').'/daftar-trial?program='.$slot->program_id.'&slot='.$slot->id;
        $wa = app(QontakWhatsAppService::class);
        $sent = 0;

        foreach ($waiting as $entry) {
            if (! $entry->parent_phone) {
                continue;
            }
            try {
                $wa->send(
                    $entry->parent_phone,
                    $entry->parent_name ?: 'Orang Tua',
                    'waitlist_slot_available',
                    "Kabar baik! Kursi Trial Gratis {$progName} ({$branchName}{$trainerStr}) pada {$when} WIB kini tersedia. Daftar segera di: {$link}",
                    $slot->branch_id
                );
                $sent++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }

    public static function notifyForSlotId(?int $slotId): int
    {
        if (! $slotId) {
            return 0;
        }
        $slot = TrialSlot::find($slotId);

        return $slot ? self::notifyForSlot($slot) : 0;
    }

    /** Notify all enrolled trial parents when an admin changes the date/time, branch, or trainer of a TrialSlot (MF-15). */
    public static function notifySlotChanged(TrialSlot $slot): int
    {
        $slot->loadMissing('program:id,name', 'branch:id,name', 'trainer:id,name', 'leads.parent');
        if ($slot->leads->isEmpty()) {
            return 0;
        }

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $when = $slot->starts_at->copy()->setTimezone($tz)->format('d/m/Y H:i');
        $progName = $slot->program?->name ?? 'Trial';
        $branchName = $slot->branch?->name ?? 'Cabang';
        $trainerStr = $slot->trainer?->name ? ' bersama Kak '.$slot->trainer->name : '';

        $notifier = app(ParentNotifier::class);
        $wa = app(QontakWhatsAppService::class);
        $count = 0;

        foreach ($slot->leads as $lead) {
            $parent = $lead->parent;
            $msg = "Pembaruan jadwal trial {$lead->name} ({$progName}): jadwal terbaru {$when} WIB di {$branchName}{$trainerStr}. Anda dapat menjadwalkan ulang di Portal Orang Tua jika berhalangan.";
            try {
                if ($parent) {
                    $notifier->notify($parent, 'trial_slot_updated', 'Perubahan jadwal trial', $msg, [
                        'lead_id' => $lead->id,
                        'trial_slot_id' => $slot->id,
                    ]);
                }
                if ($parent?->phone) {
                    $wa->send($parent->phone, $parent->name, 'trial_slot_updated', $msg, $slot->branch_id, $parent);
                }
                $count++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $count;
    }
}
