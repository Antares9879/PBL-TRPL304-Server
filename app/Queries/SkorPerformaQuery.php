<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;

/** Masukan & penulisan skor_performa (Modul 7 Mode 3). Penambahan di luar daftar konvensi 2.10 — lihat serah terima. */
final class SkorPerformaQuery
{
    private const UKURAN_BATCH = 1000;

    /** @return list<array{id:int, jenis_kelamin:string}> breeding stock aktif terverifikasi */
    public function populasi(): array
    {
        $hasil = [];
        foreach (DB::table('domba')
            ->where('status', 'breeding_stock')
            ->where('status_verifikasi', 'terverifikasi')
            ->orderBy('id')
            ->get(['id', 'jenis_kelamin']) as $b) {
            $hasil[] = ['id' => (int) $b->id, 'jenis_kelamin' => $b->jenis_kelamin];
        }

        return $hasil;
    }

    /**
     * Berat sapih per individu: entri berberat pada umur [min, maks] hari sejak tanggal_lahir, paling dekat hari acuan;
     * seri (termasuk koreksi pada tanggal yang sama) → id terbesar.
     *
     * @return array<int,float> domba_id => berat (kg)
     */
    public function beratSapih(int $umurMin, int $umurMaks, int $umurAcuan): array
    {
        $baris = DB::table('performa_domba as p')
            ->join('domba as d', 'd.id', '=', 'p.domba_id')
            ->where('d.status', 'breeding_stock')
            ->where('d.status_verifikasi', 'terverifikasi')
            ->whereNotNull('d.tanggal_lahir')
            ->whereNotNull('p.berat')
            ->whereRaw('DATEDIFF(p.tanggal_catat, d.tanggal_lahir) BETWEEN ? AND ?', [$umurMin, $umurMaks])
            ->get(['p.id', 'p.domba_id', 'p.berat', DB::raw('DATEDIFF(p.tanggal_catat, d.tanggal_lahir) AS umur')]);

        $terbaik = [];
        foreach ($baris as $b) {
            $domba = (int) $b->domba_id;
            $jarak = abs((int) $b->umur - $umurAcuan);
            $id = (int) $b->id;
            if (! isset($terbaik[$domba]) || [$jarak, -$id] < [$terbaik[$domba][0], -$terbaik[$domba][1]]) {
                $terbaik[$domba] = [$jarak, $id, (float) $b->berat];
            }
        }

        return array_map(fn (array $t): float => $t[2], $terbaik);
    }

    /**
     * Upsert skor + hapus skor individu yang tidak lagi breeding stock. `terakhir_dihitung` eksplisit.
     *
     * @param  list<array{domba_id:int, skor_performa:?float, status_data:string, catatan_agregasi:?string, terakhir_dihitung:string}>  $baris
     * @param  list<int>  $idPopulasi
     */
    public function tulis(array $baris, array $idPopulasi): void
    {
        foreach (array_chunk($baris, self::UKURAN_BATCH) as $potongan) {
            DB::table('skor_performa')->upsert(
                $potongan,
                ['domba_id'],
                ['skor_performa', 'status_data', 'catatan_agregasi', 'terakhir_dihitung'],
            );
        }

        $hapus = DB::table('skor_performa');
        $idPopulasi === [] ? $hapus->delete() : $hapus->whereNotIn('domba_id', $idPopulasi)->delete();
    }
}
