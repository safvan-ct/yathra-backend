<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Scheduled cleanup. Needs ONE cron entry on the server (Hostinger: hPanel -> Advanced -> Cron Jobs):
|   * * * * * cd /path/to/yathra-backend && php artisan schedule:run >> /dev/null 2>&1
*/

// Monitoring rows older than security.monitoring.retention_days (30) and expired OTPs.
Schedule::command('model:prune', [
    '--model' => [
        \App\Models\ApiRequestLog::class,
        \App\Models\SecurityEvent::class,
        \App\Models\SlowQuery::class,
        \App\Models\OtpVerification::class,
        \App\Models\ActivityLog::class, // security.activity_logs.retention_days (365)
    ],
])->dailyAt('03:00')->withoutOverlapping();

// Expired Sanctum tokens (kept 24h after expiry, then deleted).
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:15');
