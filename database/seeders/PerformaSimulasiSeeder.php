<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Support\HanyaNonProduction;
use Database\Seeders\Support\PerformaGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Riwayat performa dengan kelengkapan bervariasi (sebagian individu sengaja "data tidak cukup"). */
class PerformaSimulasiSeeder extends Seeder
{
    use HanyaNonProduction;

    public function run(): void
    {
        $this->pastikanBukanProduction();

        if (DB::table('performa_domba')->exists()) {
            $this->command?->warn('PerformaSimulasiSeeder dilewati: performa_domba sudah berisi data (tabel append-only, tidak bisa dikosongkan oleh akun aplikasi).');

            return;
        }

        $domba = DB::table('domba')
            ->select('id', 'jenis_kelamin', 'tanggal_lahir', 'ras', 'status', 'sumber_entri', 'status_verifikasi', 'riwayat_perkawinan_id')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        if ($domba === []) {
            throw new RuntimeException('Tabel domba kosong. Jalankan DombaSimulasiSeeder dulu (atau gunakan php artisan db:seed).');
        }

        $userIds = User::query()->where('status', 'aktif')->pluck('id')->all();
        if ($userIds === []) {
            throw new RuntimeException('Tidak ada user aktif untuk kolom dicatat_oleh. Jalankan UserSeeder dulu (atau gunakan php artisan db:seed).');
        }

        $baris = (new PerformaGenerator(userIds: $userIds))->generate($domba);

        DB::transaction(function () use ($baris): void {
            foreach (array_chunk($baris, 1000) as $chunk) {
                DB::table('performa_domba')->insert($chunk);
            }
        });

        $this->command?->info('PerformaSimulasiSeeder: ' . count($baris) . ' catatan performa untuk ' . count($domba) . ' domba.');
    }
}
