<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Support\HanyaNonProduction;
use Database\Seeders\Support\PedigreeGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * ±2000 domba + riwayat_perkawinan + silsilah simulasi (bagian 8 konvensi).
 * Parameter distribusi ada di PedigreeGenerator; angka rasio & persentase adalah ASUMSI TIM, bukan fakta dari klien.
 *
 * Memakai DB::table()->insert() (bukan Eloquent) karena id diisi eksplisit agar FK silsilah konsisten.
 * Hanya butuh INSERT & SELECT → cukup dengan akun smartbreeding_app (tanpa DELETE/TRUNCATE).
 */
class DombaSimulasiSeeder extends Seeder
{
    use HanyaNonProduction;

    public function run(): void
    {
        $this->pastikanBukanProduction();

        // Akun aplikasi tidak punya DELETE/TRUNCATE pada domba → tidak bisa "mengulang"; hentikan agar tidak menggandakan data.
        if (DB::table('domba')->exists()) {
            $this->command?->warn('DombaSimulasiSeeder dilewati: tabel domba sudah berisi data. Untuk mengulang: php artisan migrate:fresh --seed --database=mysql_migrate');

            return;
        }

        $pelaporIds = User::query()->where('status', 'aktif')->pluck('id')->all();
        $hasil = (new PedigreeGenerator(pelaporIds: $pelaporIds))->generate();

        // Satu transaksi: kegagalan di tengah tidak meninggalkan data setengah jadi (yang juga akan memblokir seeder ini lewat cek di atas)
        DB::transaction(function () use ($hasil): void {
            foreach ($hasil['generasi'] as $generasi) {
                // Urutan wajib: riwayat generasi ini (butuh tetua generasi lama) → domba generasi ini (butuh riwayat & tetua)
                foreach (array_chunk($generasi['riwayat'], 500) as $chunk) {
                    DB::table('riwayat_perkawinan')->insert($chunk);
                }
                foreach (array_chunk($generasi['domba'], 500) as $chunk) {
                    DB::table('domba')->insert($chunk);
                }
            }
        });

        $r = $hasil['ringkasan'];
        $this->command?->info(sprintf(
            'DombaSimulasiSeeder: %d domba (%d breeding stock: %d jantan / %d betina), %d riwayat perkawinan, %d foundation stock, %d silsilah hilang tanpa flag, %d pending.',
            $r['domba'], $r['breeding_stock'], $r['breeding_jantan'], $r['breeding_betina'],
            $r['riwayat_perkawinan'], $r['foundation'], $r['silsilah_hilang_tanpa_flag'], $r['pending'],
        ));
    }
}
