<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// SYS-04: tiap hari pukul 08.00 WIB.
Schedule::command('afterschola:daily-maintenance')->dailyAt('07:30')->timezone(config('app.display_timezone'));
Schedule::command('invoices:send-reminders')->dailyAt('08:00')->timezone(config('app.display_timezone'));
Schedule::command('hr:notify-expiring-contracts')->dailyAt('08:30')->timezone(config('app.display_timezone'));
