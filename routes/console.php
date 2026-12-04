<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * SathiConnect maintenance schedule (run `php artisan schedule:work` locally,
 * or `* * * * * php artisan schedule:run` via cron in production).
 * Retention of messages/audit/reports is NOT automated here: blueprint §12.4
 * requires supervisor review before any purge.
 */
use Illuminate\Support\Facades\Schedule;

Schedule::command('auth:clear-resets users')->hourly()->withoutOverlapping();
Schedule::command('auth:clear-resets admins')->hourly()->withoutOverlapping();
Schedule::command('sathi:requests:expire-stale')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('sathi:activities:auto-complete')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('sathi:activities:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('sathi:rides:generate-series')->hourly()->withoutOverlapping();
Schedule::command('sathi:digest:weekly')->weeklyOn(0, '08:00')->timezone((string) config('app.display_timezone', 'Asia/Kathmandu'))->withoutOverlapping();
