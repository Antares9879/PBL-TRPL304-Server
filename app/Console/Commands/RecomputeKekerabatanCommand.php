<?php

namespace App\Console\Commands;

use App\Services\KekerabatanService;
use Illuminate\Console\Command;

/** Signature HARUS persis `kekerabatan:recompute {--full}` — DatabaseSeeder::hitungUlang() memanggilnya lewat Artisan::call. */
class RecomputeKekerabatanCommand extends Command
{
    protected $signature = 'kekerabatan:recompute {--full : Hitung ulang seluruh jantan × betina breeding stock} {--domba= : Hitung ulang satu individu (id)}';

    protected $description = 'Hitung ulang cache kekerabatan (sinkron, tanpa antrian)';

    public function handle(KekerabatanService $service): int
    {
        $full = (bool) $this->option('full');
        $domba = $this->option('domba');

        if ($full === ($domba !== null)) {
            $this->error('Pilih tepat satu: --full atau --domba=<id>.');

            return self::FAILURE;
        }

        if ($full) {
            $r = $service->hitungPenuh();
            $this->info("Recompute penuh: {$r['baris']} pasangan ({$r['jantan']} jantan × {$r['betina']} betina), {$r['detik']} dtk, puncak {$r['memori_mb']} MB.");

            return self::SUCCESS;
        }

        if (! ctype_digit((string) $domba) || (int) $domba < 1) {
            $this->error('--domba harus berupa id bilangan bulat positif.');

            return self::FAILURE;
        }

        $r = $service->hitungInkremental((int) $domba);
        $this->info("Recompute individu #{$domba}: {$r['baris']} pasangan.");

        return self::SUCCESS;
    }
}
