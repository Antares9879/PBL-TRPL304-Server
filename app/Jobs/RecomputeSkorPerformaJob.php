<?php

namespace App\Jobs;

use App\Services\PerformaScoreService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Renormalisasi penuh skor performa. Alasan unique/afterCommit/timeout: lihat RecomputeKekerabatanJob. */
class RecomputeSkorPerformaJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 5;

    public int $uniqueFor = 300;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(PerformaScoreService $service): void
    {
        $service->hitungSemua();
    }
}
