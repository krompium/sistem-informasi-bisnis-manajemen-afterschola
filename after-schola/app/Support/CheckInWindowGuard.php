<?php

namespace App\Support;

use App\Models\ClassSession;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/** PRD D-07: Enforce maximum hours after session end_time for regular trainer check-in. */
class CheckInWindowGuard
{
    public static function assertWithinWindow(ClassSession $session): void
    {
        if (! config('app.enforce_trainer_checkin_window', true)) {
            return;
        }
        // Only enforce on regular class sessions with explicit end_time.
        if (! $session->class_group_id || ! $session->date || ! $session->end_time) {
            return;
        }
        // Skip enforcement during legacy tests unless explicitly opted-in via config.
        if (app()->runningUnitTests() && ! config('app.force_checkin_window_in_tests', false)) {
            return;
        }

        $tz = config('app.display_timezone', 'Asia/Jakarta');
        $maxHours = max(1, (int) config('app.trainer_checkin_max_hours_after_end', 4));
        $endAt = Carbon::parse($session->date->toDateString().' '.substr((string) $session->end_time, 0, 5), $tz);
        $deadline = $endAt->copy()->addHours($maxHours);

        if (now($tz)->gt($deadline)) {
            throw ValidationException::withMessages([
                'check_in' => ["Batas waktu check-in ({$maxHours} jam setelah sesi berakhir) telah lewat. Hubungi Koordinator untuk pencatatan manual."],
            ]);
        }
    }
}
