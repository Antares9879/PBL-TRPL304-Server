<?php

namespace App\Queries;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rincian "entri" per pengguna untuk halaman daftar (Modul 8). Satu query agregat per sumber untuk SEMUA id pada
 * halaman (bukan per baris). Penambahan di luar daftar konvensi 2.10 — lihat serah terima.
 *
 * Definisi (ASUMSI TIM, bukan metrik kinerja):
 *  - performa              : performa_domba.dicatat_oleh dengan client_uuid IS NOT NULL (entri manual lewat endpoint;
 *                            bobot lahir otomatis dari laporan kelahiran ber-client_uuid NULL tidak dihitung)
 *  - domba_dibuat          : audit_log action=create, object_table=domba, result=success
 *  - perkawinan            : audit_log action=create, object_table=riwayat_perkawinan, result=success
 *  - kelahiran_dilaporkan  : riwayat_perkawinan.dilaporkan_oleh
 * Tidak terhitung: impor CSV (tanpa audit/pelaku), data seeder (tanpa audit), entri performa seeder ber-UUID NULL.
 * Bergantung pada retensi audit_log (belum diputuskan).
 */
final class UserEntriQuery
{
    public const NOL = ['performa' => 0, 'domba_dibuat' => 0, 'perkawinan' => 0, 'kelahiran_dilaporkan' => 0];

    /**
     * @param  list<int>  $ids
     * @return array<int, array{performa:int, domba_dibuat:int, perkawinan:int, kelahiran_dilaporkan:int}>
     */
    public function hitung(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $hasil = [];
        foreach ($ids as $id) {
            $hasil[$id] = self::NOL;
        }

        $this->isi($hasil, 'performa', DB::table('performa_domba')
            ->whereNotNull('client_uuid')->whereIn('dicatat_oleh', $ids)
            ->groupBy('dicatat_oleh')
            ->get(['dicatat_oleh as uid', DB::raw('COUNT(*) as n')]));

        $this->isi($hasil, 'domba_dibuat', $this->audit('domba', $ids));
        $this->isi($hasil, 'perkawinan', $this->audit('riwayat_perkawinan', $ids));

        $this->isi($hasil, 'kelahiran_dilaporkan', DB::table('riwayat_perkawinan')
            ->whereNotNull('dilaporkan_oleh')->whereIn('dilaporkan_oleh', $ids)
            ->groupBy('dilaporkan_oleh')
            ->get(['dilaporkan_oleh as uid', DB::raw('COUNT(*) as n')]));

        return $hasil;
    }

    /** @param  list<int>  $ids */
    private function audit(string $tabel, array $ids): Collection
    {
        return DB::table('audit_log')
            ->where('action', 'create')->where('object_table', $tabel)->where('result', 'success')
            ->whereIn('actor_user_id', $ids)
            ->groupBy('actor_user_id')
            ->get(['actor_user_id as uid', DB::raw('COUNT(*) as n')]);
    }

    /** @param  array<int,array<string,int>>  $hasil */
    private function isi(array &$hasil, string $kunci, iterable $baris): void
    {
        foreach ($baris as $b) {
            $hasil[(int) $b->uid][$kunci] = (int) $b->n;
        }
    }
}
