<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tahap 4 — VIEW. Jalankan dengan akun migrasi (--database=mysql_migrate).
 * Sengaja TIDAK memuat sumber_entri, riwayat_perkawinan_id, sire_id, dam_id.
 * Catatan: DEFINER view = akun yang menjalankan migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP VIEW IF EXISTS vw_kandidat_pasangan');
        DB::statement(<<<'SQL'
            CREATE VIEW vw_kandidat_pasangan AS
            SELECT
                d.id,
                d.tag_id,
                d.nama,
                d.jenis_kelamin,
                d.tanggal_lahir,
                d.status,
                sp.skor_performa,
                sp.status_data
            FROM domba d
            LEFT JOIN skor_performa sp ON sp.domba_id = d.id
            WHERE d.status = 'breeding_stock'
              AND d.status_verifikasi = 'terverifikasi'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS vw_kandidat_pasangan');
    }
};
