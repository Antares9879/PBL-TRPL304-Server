<?php

namespace App\Services;

use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Modul 3 — pencatatan performa (append-only, idempoten lewat client_uuid).
 *
 * Aturan yang diasumsikan (keputusan default, belum disetujui klien):
 *  - Koreksi data = entri BARU; tidak ada update/delete. Penghitung skor (Modul 7) harus memakai entri
 *    terbaru untuk pasangan (domba_id, tanggal_catat) yang sama.
 *  - Domba berstatus pending atau non_aktif tidak bisa dicatat lewat endpoint ini.
 *  - Pengiriman ulang client_uuid dengan isi sama → entri lama dikembalikan (bukan error).
 *  - Skor performa TIDAK dihitung ulang di sini; recompute dijadwalkan terpisah (Modul 7).
 */
class PerformaService
{
    /**
     * Jalur endpoint: terapkan aturan keadaan domba lalu catat secara idempoten.
     *
     * @param  array{client_uuid:string, domba_id:int, tanggal_catat:string, berat?:mixed, bcs_score?:mixed, catatan_kesehatan?:?string}  $data
     * @return array{performa: PerformaDomba, baru: bool}
     */
    public function store(array $data, User $pencatat): array
    {
        $uuid = $data['client_uuid'];

        // Replay DIPERIKSA DULU, sebelum aturan keadaan domba: entri yang sudah diterima tidak boleh
        // ditolak saat retry hanya karena domba-nya dinonaktifkan di sela-sela.
        if ($ada = $this->cariByUuid($uuid)) {
            return $this->sebagaiReplay($ada, $data);
        }

        $domba = Domba::query()->findOrFail($data['domba_id']);
        $this->pastikanBisaDicatat($domba, $data['tanggal_catat']);

        try {
            $performa = $this->catat($domba->getKey(), $data, $pencatat->getKey(), $uuid);
        } catch (UniqueConstraintViolationException $e) {
            // Dua request dengan UUID sama berpacu: yang kalah dari unique index diperlakukan sebagai replay.
            $ada = $this->cariByUuid($uuid) ?? throw $e;

            return $this->sebagaiReplay($ada, $data);
        }

        return ['performa' => $performa, 'baru' => true];
    }

    /**
     * Penulisan mentah SATU baris — juga dipakai PerkawinanService::laporkanKelahiran (Modul 4) di dalam
     * transaksinya untuk bobot lahir (client_uuid NULL = entri buatan server).
     * Sengaja TIDAK menerapkan aturan keadaan domba: anak yang baru dilaporkan berstatus pending,
     * dan bobot lahirnya justru dicatat pada saat itu.
     *
     * @param  array{tanggal_catat:string, berat?:mixed, bcs_score?:mixed, catatan_kesehatan?:?string}  $data
     */
    public function catat(int $dombaId, array $data, int $dicatatOleh, ?string $clientUuid = null): PerformaDomba
    {
        $performa = new PerformaDomba([
            'client_uuid' => $clientUuid,
            'domba_id' => $dombaId,
            'tanggal_catat' => $data['tanggal_catat'],
            'berat' => $data['berat'] ?? null,
            'bcs_score' => $data['bcs_score'] ?? null,
            'catatan_kesehatan' => $data['catatan_kesehatan'] ?? null,
        ]);

        // dicatat_oleh tidak fillable (mencegah pemalsuan pencatat lewat payload)
        $performa->dicatat_oleh = $dicatatOleh;
        $performa->save();

        return $performa;
    }

    /** Riwayat satu domba, terbaru dulu. */
    public function riwayat(int $dombaId, int $limit = 20): CursorPaginator
    {
        return PerformaDomba::query()
            ->where('domba_id', $dombaId)
            ->orderByDesc('tanggal_catat')
            ->orderByDesc('id') // pemutus seri, wajib unik agar cursor stabil
            ->cursorPaginate($limit);
    }

    // ------------------------------------------------------------------ internal

    private function cariByUuid(string $uuid): ?PerformaDomba
    {
        return PerformaDomba::query()->where('client_uuid', $uuid)->first();
    }

    /**
     * @return array{performa: PerformaDomba, baru: bool}
     */
    private function sebagaiReplay(PerformaDomba $ada, array $data): array
    {
        if (! $this->isiSama($ada, $data)) {
            // Isi berbeda dengan UUID sama = bug klien; menjawab 200 akan diam-diam membuang data baru.
            throw ValidationException::withMessages([
                'client_uuid' => ['client_uuid sudah dipakai oleh entri lain dengan isi yang berbeda.'],
            ]);
        }

        return ['performa' => $ada, 'baru' => false];
    }

    private function isiSama(PerformaDomba $ada, array $data): bool
    {
        return (int) $ada->domba_id === (int) $data['domba_id']
            && $ada->tanggal_catat->format('Y-m-d') === $data['tanggal_catat']
            && self::angkaSama($ada->berat, $data['berat'] ?? null, 2)
            && self::angkaSama($ada->bcs_score, $data['bcs_score'] ?? null, 1)
            && ($ada->catatan_kesehatan ?? null) === ($data['catatan_kesehatan'] ?? null);
    }

    /** Null-aman dan toleran terhadap representasi (45.5 vs "45.50"). */
    private static function angkaSama(mixed $a, mixed $b, int $desimal): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return round((float) $a, $desimal) === round((float) $b, $desimal);
    }

    private function pastikanBisaDicatat(Domba $domba, string $tanggalCatat): void
    {
        if ($domba->status_verifikasi === StatusVerifikasi::Pending) {
            throw ValidationException::withMessages(['domba_id' => ['Domba belum diverifikasi admin.']]);
        }

        if ($domba->status === StatusDomba::NonAktif) {
            throw ValidationException::withMessages(['domba_id' => ['Domba berstatus non-aktif.']]);
        }

        if ($domba->tanggal_lahir !== null && $tanggalCatat < $domba->tanggal_lahir->format('Y-m-d')) {
            throw ValidationException::withMessages(['tanggal_catat' => ['tanggal_catat tidak boleh sebelum tanggal lahir domba.']]);
        }
    }
}
