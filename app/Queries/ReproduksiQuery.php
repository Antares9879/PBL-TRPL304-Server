<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

/**
 * Rata-rata jumlah anak per kelahiran (derived, tidak disimpan): COUNT(domba) GROUP BY riwayat_perkawinan_id.
 *  - hanya riwayat yang tanggal_kelahiran-nya terisi (belum melahirkan ≠ litter 0)
 *  - anak `kondisi: mati` ikut dihitung (kontrak Modul 4 tetap mencatatnya sebagai baris domba non_aktif)
 *  - entri manual tanpa riwayat_perkawinan tidak terhitung (keterbatasan data; dicatat di serah terima)
 */
final class ReproduksiQuery
{
    private const SQL_INDUK = <<<'SQL'
        SELECT l.dam_id AS domba_id, AVG(l.jumlah) AS rata, COUNT(*) AS n
        FROM (
            SELECT r.id, r.dam_id, COUNT(d.id) AS jumlah
            FROM riwayat_perkawinan r
            JOIN domba d ON d.riwayat_perkawinan_id = r.id
            WHERE r.tanggal_kelahiran IS NOT NULL
            GROUP BY r.id, r.dam_id
        ) l
        GROUP BY l.dam_id
        SQL;

    private const SQL_PEJANTAN = <<<'SQL'
        SELECT l.sire_id AS domba_id, AVG(l.jumlah) AS rata, COUNT(*) AS n
        FROM (
            SELECT r.id, r.sire_id, COUNT(d.id) AS jumlah
            FROM riwayat_perkawinan r
            JOIN domba d ON d.riwayat_perkawinan_id = r.id
            WHERE r.tanggal_kelahiran IS NOT NULL
            GROUP BY r.id, r.sire_id
        ) l
        GROUP BY l.sire_id
        SQL;

    /** @return array<int,float> dam_id => rata-rata jumlah anak (sinyal langsung) */
    public function rataAnakPerInduk(): array
    {
        return $this->petakan(DB::select(self::SQL_INDUK));
    }

    /** @return array<int,float> sire_id => rata-rata jumlah anak (sinyal tidak langsung) */
    public function rataAnakPerPejantan(): array
    {
        return $this->petakan(DB::select(self::SQL_PEJANTAN));
    }

    /** @param  array<int,object>  $baris */
    private function petakan(array $baris): array
    {
        $hasil = [];
        foreach ($baris as $b) {
            $hasil[(int) $b->domba_id] = (float) $b->rata;
        }

        return $hasil;
    }
}
