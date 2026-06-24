<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Re-sync the raw source data every hour, then rebuild the cache tables the
// prediction algorithm reads from — so live results surface within the hour.
// cache:rebuild runs a few minutes after the fetch so it works on fresh data.
Schedule::command('data:fetch')->hourly()->withoutOverlapping();
Schedule::command('cache:rebuild')->hourlyAt(15)->withoutOverlapping();

// Refine the model once a day: backtest predictions against actual results and
// auto-tune the coefficients to minimise RPS. model:tune persists only when it
// improves on the current config and rebuilds the cache itself afterwards. Runs
// at 05:30, after that hour's fetch + rebuild, so it tunes on the freshest data.
Schedule::command('model:tune')->dailyAt('05:30')->withoutOverlapping();
