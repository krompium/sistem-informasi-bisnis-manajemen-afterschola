<?php

namespace App\Support;

use App\Models\ClassSession;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/** PRD D-07 + Patch 22: Enforce configurable maximum hours after session end_time for regular trainer check-in. */
class CheckInWindowGuard
{
    public static function assertWithinWindow(ClassSession $session): void
    {
        if (! config('app.enforce_trainer_checkin_window', true)) {
            return;
        }
        if (! $session->class_group_id || ! $session->date || ! $session->end_time) {
            return;
        }
        if (app()->runningUnitTests() && ! config('app.force_checkin_window_in_tests', false)) {
            return;
        }

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $maxHours = OperationalPolicy::trainerCheckinMaxHours();
        $endAt = Carbon::parse($session->date->toDateString().' '.substr((string) $session->end_time, 0, 5), $tz);
        $deadline = $endAt->copy()->addHours($maxHours);

        if (now($tz)->gt($deadline)) {
            throw ValidationException::withMessages([
                'check_in' => ["Batas waktu check-in ({$maxHours} jam setelah sesi berakhir) telah lewat. Hubungi Koordinator untuk pencatatan manual."],
            ]);
        }
    }
}
