<?php

use App\Console\Commands\PurgeDeletedCases;
use App\Console\Commands\PurgeUnverifiedRegistrations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 毎日自動で動かすもの。本番では、サーバーの cron で「php artisan schedule:run」を毎分動かす設定が要る（Task 33・34）
Schedule::command(PurgeDeletedCases::class)->dailyAt('3:00');
Schedule::command(PurgeUnverifiedRegistrations::class)->dailyAt('3:30');
