<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            DombaSimulasiSeeder::class,
            PerformaSimulasiSeeder::class,
        ]);

        $this->hitungUlang();
    }

    /**
     * Recompute kekerabatan & skor performa (konvensi 2.16). Command-nya baru ada setelah service/job dibuat,
     * jadi dilewati dengan peringatan bila belum terdaftar — bukan error.
     */
    private function hitungUlang(): void
    {
        $perintah = [
            'kekerabatan:recompute'   => ['--full' => true],
            'skor-performa:recompute' => [],
        ];

        foreach ($perintah as $nama => $opsi) {
            if (! array_key_exists($nama, Artisan::all())) {
                $this->command?->warn("Command {$nama} belum tersedia — jalankan manual setelah modul kekerabatan selesai.");

                continue;
            }

            $this->command?->info("Menjalankan {$nama} ...");
            Artisan::call($nama, $opsi, $this->command?->getOutput());
        }
    }
}
