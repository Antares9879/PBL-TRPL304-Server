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

// Hapus baris token Sanctum yang sudah kedaluwarsa lebih dari 24 jam (masa tenggang untuk investigasi
// keluhan "tiba-tiba logout"). Ini kebersihan tabel, BUKAN mekanisme keamanan: token kedaluwarsa
// sudah ditolak Sanctum (401) tanpa job ini. Memakai DELETE pada personal_access_tokens (sudah ada di GRANT).
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:30')->timezone('Asia/Jakarta');
