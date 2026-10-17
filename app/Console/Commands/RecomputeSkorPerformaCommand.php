<?php

namespace App\Console\Commands;

use App\Services\PerformaScoreService;
use Illuminate\Console\Command;

class RecomputeSkorPerformaCommand extends Command
{
    protected $signature = 'skor-performa:recompute';

    protected $description = 'Hitung ulang skor performa seluruh breeding stock (sinkron, tanpa antrian)';

    public function handle(PerformaScoreService $service): int
    {
        $r = $service->hitungSemua();
        $this->info("Skor performa: {$r['individu']} individu ({$r['cukup']} cukup, {$r['tidak_cukup']} tidak cukup), {$r['detik']} dtk.");

        return self::SUCCESS;
    }
}
