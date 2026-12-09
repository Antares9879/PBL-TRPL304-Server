<?php

namespace App\Queries;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Akses tabel kekerabatan_cache (composite PK; BUKAN model Eloquent) + pemuatan data masukan Modul 7.
 * Nilai query lewat binding; identifier dinamis dipilih hanya dari allow-list.
 */
final class KekerabatanCacheQuery
{
    private const UKURAN_BATCH = 1000;

    /**
     * Seluruh silsilah (±2000 baris) dalam SATU query; dipakai KekerabatanCalculator.
     *
     * @return list<array{id:int, sire_id:?int, dam_id:?int, is_foundation_stock:bool}>
     */
    public function silsilah(): array
    {
        $hasil = [];
        foreach (DB::table('domba')->get(['id', 'sire_id', 'dam_id', 'is_foundation_stock']) as $b) {
            $hasil[] = [
                'id' => (int) $b->id,
                'sire_id' => $b->sire_id === null ? null : (int) $b->sire_id,
                'dam_id' => $b->dam_id === null ? null : (int) $b->dam_id,
                'is_foundation_stock' => (bool) $b->is_foundation_stock,
            ];
        }

        return $hasil;
    }

    /**
     * Breeding stock aktif terverifikasi, dipisah menurut jenis kelamin (urut id).
     *
     * @return array{jantan:list<int>, betina:list<int>}
     */
    public function idBreeding(): array
    {
        $hasil = ['jantan' => [], 'betina' => []];
        $baris = DB::table('domba')
            ->where('status', 'breeding_stock')
            ->where('status_verifikasi', 'terverifikasi')
            ->orderBy('id')
            ->get(['id', 'jenis_kelamin']);

        foreach ($baris as $b) {
            $hasil[$b->jenis_kelamin][] = (int) $b->id;
        }

        return $hasil;
    }

    /** @return ?array{jenis_kelamin:string, status:string, status_verifikasi:string} */
    public function infoDomba(int $id): ?array
    {
        $b = DB::table('domba')->where('id', $id)->first(['jenis_kelamin', 'status', 'status_verifikasi']);

        return $b === null ? null : [
            'jenis_kelamin' => $b->jenis_kelamin,
            'status' => $b->status,
            'status_verifikasi' => $b->status_verifikasi,
        ];
    }

    /** @return ?array{nilai_f:float, label_risiko:string, tingkat_kepercayaan_data:string} */
    public function find(int $jantanId, int $betinaId): ?array
    {
        $b = DB::table('kekerabatan_cache')
            ->where('pasangan_id_1', $jantanId)
            ->where('pasangan_id_2', $betinaId)
            ->first(['nilai_f', 'label_risiko', 'tingkat_kepercayaan_data']);

        return $b === null ? null : [
            'nilai_f' => (float) $b->nilai_f,
            'label_risiko' => $b->label_risiko,
            'tingkat_kepercayaan_data' => $b->tingkat_kepercayaan_data,
        ];
    }

    /**
     * Semua baris cache untuk satu individu basis (pasangan_id_1 = jantan, pasangan_id_2 = betina).
     *
     * @return list<array{lawan_id:int, nilai_f:float, label_risiko:string, tingkat_kepercayaan_data:string}>
     */
    public function untukBasis(int $dombaId, string $jenisKelamin): array
    {
        [$kolomBasis, $kolomLawan] = match ($jenisKelamin) {
            'jantan' => ['pasangan_id_1', 'pasangan_id_2'],
            'betina' => ['pasangan_id_2', 'pasangan_id_1'],
            default => throw new InvalidArgumentException('Jenis kelamin basis tidak valid.'),
        };

        $hasil = [];
        foreach (DB::table('kekerabatan_cache')->where($kolomBasis, $dombaId)
            ->get([$kolomLawan.' as lawan_id', 'nilai_f', 'label_risiko', 'tingkat_kepercayaan_data']) as $b) {
            $hasil[] = [
                'lawan_id' => (int) $b->lawan_id,
                'nilai_f' => (float) $b->nilai_f,
                'label_risiko' => $b->label_risiko,
                'tingkat_kepercayaan_data' => $b->tingkat_kepercayaan_data,
            ];
        }

        return $hasil;
    }

    /**
     * Upsert per batch. `terakhir_dihitung` WAJIB ada di tiap baris dan ikut di-update
     * (kolom tanpa ON UPDATE; upsert() tidak melewati hook model).
     *
     * @param  list<array{pasangan_id_1:int, pasangan_id_2:int, nilai_f:float, label_risiko:string, tingkat_kepercayaan_data:string, terakhir_dihitung:string}>  $baris
     */
    public function upsertBatch(array $baris): void
    {
        foreach (array_chunk($baris, self::UKURAN_BATCH) as $potongan) {
            DB::table('kekerabatan_cache')->upsert(
                $potongan,
                ['pasangan_id_1', 'pasangan_id_2'],
                ['nilai_f', 'label_risiko', 'tingkat_kepercayaan_data', 'terakhir_dihitung'],
            );
        }
    }

    public function hapusUntuk(int $dombaId): int
    {
        return DB::table('kekerabatan_cache')
            ->where('pasangan_id_1', $dombaId)
            ->orWhere('pasangan_id_2', $dombaId)
            ->delete();
    }

    /**
     * Cache = hasil kali jantan × betina breeding stock, jadi baris basi = baris yang salah satu anggotanya
     * tidak lagi ada di himpunan itu.
     *
     * @param  list<int>  $jantan
     * @param  list<int>  $betina
     */
    public function hapusBasi(array $jantan, array $betina): int
    {
        $q = DB::table('kekerabatan_cache');
        if ($jantan === [] || $betina === []) {
            return $q->delete();
        }

        return $q->where(function ($w) use ($jantan, $betina): void {
            $w->whereNotIn('pasangan_id_1', $jantan)->orWhereNotIn('pasangan_id_2', $betina);
        })->delete();
    }

    /**
     * Atribut tampilan + skor performa untuk sekumpulan individu (satu query).
     *
     * @param  list<int>  $ids
     * @return array<int,array{tag_id:?string, skor_performa:?float, status_data:?string, catatan_agregasi:?string}>
     */
    public function atributDenganSkor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $hasil = [];
        foreach (DB::table('domba as d')
            ->leftJoin('skor_performa as sp', 'sp.domba_id', '=', 'd.id')
            ->whereIn('d.id', $ids)
            ->get(['d.id', 'd.tag_id', 'sp.skor_performa', 'sp.status_data', 'sp.catatan_agregasi']) as $b) {
            $hasil[(int) $b->id] = [
                'tag_id' => $b->tag_id,
                'skor_performa' => $b->skor_performa === null ? null : (float) $b->skor_performa,
                'status_data' => $b->status_data,
                'catatan_agregasi' => $b->catatan_agregasi,
            ];
        }

        return $hasil;
    }
}
