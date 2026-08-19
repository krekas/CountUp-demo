<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Early enough that the alerts are waiting when the office opens.
Schedule::command('poolstock:check-stock-alerts')->dailyAt('06:00');
