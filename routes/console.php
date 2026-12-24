<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Delete Sanctum tokens that expired more than 24 hours ago.
// Run by the chart's scheduler container (`php artisan schedule:work`).
Schedule::command('sanctum:prune-expired --hours=24')->daily();

Schedule::command('votes:prune-ips')->daily();

Schedule::command('tutorials:prune-events')->daily();

Schedule::command('problem-reports:prune')->daily();

Schedule::command('crash-reports:prune')->daily();

Schedule::call(fn () => Cache::forever(config('metrics.scheduler_heartbeat_key'), time()))
    ->everyMinute()
    ->name('metrics:scheduler-heartbeat');

// Achievements (spec 024): retire ended seasonal entries and recompute rarity, at night.
Schedule::command('achievements:nightly')->dailyAt('04:10');

// Orbital contract (spec 033): evening lift, Monday opening, payouts. A late run catches up.
Schedule::command('contracts:advance')->everyMinute()->withoutOverlapping(5)->when(fn () => (bool) config('contracts.enabled'));
