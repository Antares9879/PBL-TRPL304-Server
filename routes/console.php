<?php

use App\Jobs\RecomputeSkorPerformaJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Renormalisasi skor performa penuh tiap dini hari WIB (pengaman bila tidak terpicu oleh import).
// Butuh `php artisan schedule:work` (dev) atau cron/Task Scheduler (server).
Schedule::job(new RecomputeSkorPerformaJob)->dailyAt('02:00')->timezone('Asia/Jakarta');
