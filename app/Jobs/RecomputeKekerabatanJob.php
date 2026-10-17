<?php

namespace App\Jobs;

use App\Services\KekerabatanService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Recompute cache kekerabatan: penuh (dombaId null) atau inkremental (satu individu).
 *
 * - afterCommit() di konstruktor: job TIDAK masuk antrian sebelum transaksi pemanggil commit
 *   (config/queue.php `after_commit` = false; verify/bulkVerify membungkus DB::transaction).
 * - ShouldBeUniqueUntilProcessing (bukan ShouldBeUnique): dispatch yang datang SAAT job sama sedang berjalan tetap
 *   diterima dan diantrikan satu kali lagi, jadi perubahan setelah snapshot tidak hilang. Trade-off: bila transaksi
 *   pemanggil di-rollback, kunci unik tertahan sampai $uniqueFor habis (maks. 5 menit).
 * - Tumpang tindih antar-job (penuh vs inkremental) dicegah di KekerabatanService lewat Cache::lock.
 * - $timeout WAJIB di bawah queue.connections.database.retry_after (set DB_QUEUE_RETRY_AFTER ≥ 600), kalau tidak
 *   job yang masih berjalan dianggap macet dan diambil worker lain.
 */
class RecomputeKekerabatanJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 5;

    public int $uniqueFor = 300;

    public function __construct(public readonly ?int $dombaId = null)
    {
        $this->afterCommit();
    }

    public static function penuh(): self
    {
        return new self(null);
    }

    public static function inkremental(int $dombaId): self
    {
        return new self($dombaId);
    }

    public function uniqueId(): string
    {
        return $this->dombaId === null ? 'penuh' : 'domba-'.$this->dombaId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 60, 120];
    }

    public function handle(KekerabatanService $service): void
    {
        $this->dombaId === null
            ? $service->hitungPenuh()
            : $service->hitungInkremental($this->dombaId);
    }
}
