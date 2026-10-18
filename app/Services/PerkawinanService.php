<?php

namespace App\Services;

use App\Enums\JenisKelamin;
use App\Enums\KondisiAnak;
use App\Enums\StatusDomba;
use App\Enums\StatusVerifikasi;
use App\Enums\SumberEntri;
use App\Exceptions\KelahiranSudahDilaporkanException;
use App\Exceptions\PerkawinanSudahAdaException;
use App\Exceptions\TagIdBentrokException;
use App\Models\Domba;
use App\Models\RiwayatPerkawinan;
use App\Models\User;
use App\Support\AturanPerkawinan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Modul 4 — riwayat perkawinan & pelaporan kelahiran.
 *
 * Keputusan yang dipakai (disetujui tim):
 *  - Laporan kelahiran = SATU transaksi all-or-nothing; baris riwayat dikunci (lockForUpdate) lalu dibaca ULANG
 *    di dalam kunci (model hasil route binding bisa basi).
 *  - tag_id anak opsional; keunikan diputuskan constraint DB (tanpa rule unique di request) → rollback total + 409.
 *  - Audit sukses ditulis di dalam transaksi; audit gagal (tag_id bentrok) di LUAR transaksi dengan result=failed.
 *  - Tidak ada recompute Modul 7: anak baru pending/mati bukan kandidat; skor induk diperbarui jadwal harian.
 */
class PerkawinanService
{
    public function __construct(private readonly PerformaService $performa) {}

    /**
     * @param  array{sire_id?:int, dam_id?:int, sudah_melahirkan?:?bool}  $filter
     */
    public function daftar(array $filter, int $limit): CursorPaginator
    {
        $q = RiwayatPerkawinan::query();

        if (isset($filter['sire_id'])) {
            $q->where('sire_id', $filter['sire_id']);
        }
        if (isset($filter['dam_id'])) {
            $q->where('dam_id', $filter['dam_id']);
        }
        if (array_key_exists('sudah_melahirkan', $filter) && $filter['sudah_melahirkan'] !== null) {
            if ($filter['sudah_melahirkan']) {
                $q->whereNotNull('tanggal_kelahiran');
            } else {
                $q->whereNull('tanggal_kelahiran');
            }
        }

        return $q->orderBy('id')->cursorPaginate($limit);
    }

    /**
     * Deklarasi perkawinan. `dilaporkan_oleh` TIDAK diisi di sini (baru terisi saat kelahiran dilaporkan);
     * pembuat deklarasi tercatat di audit_log.
     *
     * Baris induk dikunci agar dua deklarasi identik yang berpacu tidak sama-sama lolos cek duplikat
     * (tanpa unique index; lihat serah terima).
     *
     * @param  array{sire_id:int, dam_id:int, tanggal_kawin:string, blok_kandang?:?string}  $data
     */
    public function store(array $data, User $pencatat): RiwayatPerkawinan
    {
        return DB::transaction(function () use ($data, $pencatat): RiwayatPerkawinan {
            $dam = Domba::query()->lockForUpdate()->findOrFail($data['dam_id']);
            $sire = Domba::query()->findOrFail($data['sire_id']);

            $this->periksaTetua($sire, $dam, $data['tanggal_kawin']);

            $kembar = RiwayatPerkawinan::query()
                ->where('sire_id', $sire->getKey())
                ->where('dam_id', $dam->getKey())
                ->where('tanggal_kawin', $data['tanggal_kawin'])
                ->lockForUpdate()
                ->first(['id']);
            if ($kembar !== null) {
                throw new PerkawinanSudahAdaException((int) $kembar->getKey());
            }

            $riwayat = new RiwayatPerkawinan([
                'sire_id' => $sire->getKey(),
                'dam_id' => $dam->getKey(),
                'tanggal_kawin' => $data['tanggal_kawin'],
                'blok_kandang' => $data['blok_kandang'] ?? null,
            ]);
            $riwayat->save();

            AuditLogger::log(
                action: 'create',
                objectTable: 'riwayat_perkawinan',
                objectId: (int) $riwayat->getKey(),
                result: 'success',
                detail: ['sire_id' => $sire->getKey(), 'dam_id' => $dam->getKey(), 'tanggal_kawin' => $data['tanggal_kawin']],
                actorUserId: (int) $pencatat->getKey(),
            );

            return $riwayat;
        });
    }

    /**
     * @param  array{tanggal_kelahiran:string, kondisi_induk:string, anak:array<int,array<string,mixed>>}  $data
     * @return list<array{id:int, tag_id:?string, jenis_kelamin:string, kondisi:string, status:string, status_verifikasi:string, bobot_lahir:?float}>
     *
     * @throws KelahiranSudahDilaporkanException
     * @throws TagIdBentrokException
     * @throws ValidationException
     */
    public function laporkanKelahiran(RiwayatPerkawinan $perkawinan, array $data, User $pelapor): array
    {
        $anakInput = array_values($data['anak']);
        $riwayatId = (int) $perkawinan->getKey();

        try {
            return DB::transaction(fn (): array => $this->simpanKelahiran($riwayatId, $data, $anakInput, $pelapor));
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), 'tag_id')) {
                throw $e;
            }

            // Transaksi sudah di-rollback di titik ini: tidak ada anak/performa/perubahan riwayat yang tersisa.
            $this->tolakTagBentrok($riwayatId, $anakInput, $pelapor);
        }
    }

    // ------------------------------------------------------------------ internal

    /** @param  list<array<string,mixed>>  $anakInput */
    private function simpanKelahiran(int $riwayatId, array $data, array $anakInput, User $pelapor): array
    {
        // Baca ULANG di bawah kunci: instance dari route binding bisa sudah basi.
        $riwayat = RiwayatPerkawinan::query()->lockForUpdate()->findOrFail($riwayatId);

        if ($riwayat->tanggal_kelahiran !== null) {
            throw new KelahiranSudahDilaporkanException;
        }

        $tanggalLahir = $data['tanggal_kelahiran'];
        $pesan = AturanPerkawinan::tanggalKelahiranError($riwayat->tanggal_kawin->format('Y-m-d'), $tanggalLahir);
        if ($pesan !== null) {
            throw ValidationException::withMessages(['tanggal_kelahiran' => [$pesan]]);
        }

        // Query eksplisit, bukan $riwayat->sire (preventLazyLoading aktif di non-production).
        $tetua = Domba::query()->whereIn('id', [$riwayat->sire_id, $riwayat->dam_id])->get(['id', 'ras', 'kandang'])->keyBy('id');
        $sire = $tetua->get($riwayat->sire_id);
        $dam = $tetua->get($riwayat->dam_id);
        $ras = AturanPerkawinan::rasAnak($sire?->ras, $dam?->ras);
        $kandang = $dam?->kandang;

        $riwayat->tanggal_kelahiran = $tanggalLahir;
        $riwayat->kondisi_induk = $data['kondisi_induk'];
        $riwayat->dilaporkan_oleh = $pelapor->getKey();
        $riwayat->save();

        $hasil = [];
        $idAnak = [];
        $hidup = 0;
        foreach ($anakInput as $a) {
            $kondisi = KondisiAnak::from($a['kondisi']);
            $bobot = $a['bobot_lahir'] ?? null;

            $anak = new Domba([
                'tag_id' => $kondisi === KondisiAnak::Hidup ? ($a['tag_id'] ?? null) : null,
                'jenis_kelamin' => $a['jenis_kelamin'],
                'tanggal_lahir' => $tanggalLahir,
                'ras' => $ras,
                'kandang' => $kandang,
            ]);
            // Atribut berikut TIDAK fillable: selalu diatur di sini, tidak pernah dari request.
            $anak->status = AturanPerkawinan::statusAnak($kondisi);
            $anak->status_verifikasi = AturanPerkawinan::verifikasiAnak($kondisi);
            $anak->sumber_entri = SumberEntri::KelahiranTercatat;
            $anak->is_foundation_stock = false;
            $anak->sire_id = $riwayat->sire_id;
            $anak->dam_id = $riwayat->dam_id;
            $anak->riwayat_perkawinan_id = $riwayat->getKey();
            $anak->save();

            if ($bobot !== null) {
                // Entri pertama riwayat performa (append-only); client_uuid NULL = entri buatan server.
                $this->performa->catat((int) $anak->getKey(), [
                    'tanggal_catat' => $tanggalLahir,
                    'berat' => $bobot,
                ], (int) $pelapor->getKey());
            }

            $hidup += $kondisi === KondisiAnak::Hidup ? 1 : 0;
            $idAnak[] = (int) $anak->getKey();
            $hasil[] = [
                'id' => (int) $anak->getKey(),
                'tag_id' => $anak->tag_id,
                'jenis_kelamin' => $a['jenis_kelamin'] instanceof JenisKelamin ? $a['jenis_kelamin']->value : (string) $a['jenis_kelamin'],
                'kondisi' => $kondisi->value,
                'status' => $anak->status->value,
                'status_verifikasi' => $anak->status_verifikasi->value,
                'bobot_lahir' => $bobot === null ? null : (float) $bobot,
            ];
        }

        AuditLogger::log(
            action: 'laporkan_kelahiran',
            objectTable: 'riwayat_perkawinan',
            objectId: $riwayatId,
            result: 'success',
            detail: [
                'tanggal_kelahiran' => $tanggalLahir,
                'kondisi_induk' => $data['kondisi_induk'],
                'jumlah_anak' => count($idAnak),
                'jumlah_hidup' => $hidup,
                'jumlah_mati' => count($idAnak) - $hidup,
                'anak_id' => $idAnak,
            ],
            actorUserId: (int) $pelapor->getKey(),
        );

        return $hasil;
    }

    /** @param  list<array<string,mixed>>  $anakInput */
    private function tolakTagBentrok(int $riwayatId, array $anakInput, User $pelapor): never
    {
        $tagAnak = array_map(static fn (array $a): ?string => $a['tag_id'] ?? null, $anakInput);
        $diminta = array_values(array_filter($tagAnak, static fn (?string $t): bool => $t !== null));

        $bentrok = $diminta === [] ? [] : Domba::query()->whereIn('tag_id', $diminta)->pluck('tag_id')->all();
        $indeks = AturanPerkawinan::indeksTagBentrok($tagAnak, $bentrok);
        if ($indeks === []) {
            // Perbedaan collation (mis. aksen) bisa lolos dari pencocokan huruf kecil: laporkan semua tag yang dikirim.
            $indeks = array_keys(array_filter($tagAnak, static fn (?string $t): bool => $t !== null));
        }

        $errors = [];
        foreach ($indeks as $i) {
            $errors["anak.{$i}.tag_id"] = ['tag_id sudah digunakan'];
        }

        // Di luar transaksi (sudah rollback) agar jejak kegagalan tidak ikut terbuang.
        AuditLogger::log(
            action: 'laporkan_kelahiran',
            objectTable: 'riwayat_perkawinan',
            objectId: $riwayatId,
            result: 'failed',
            detail: ['alasan' => 'tag_id bentrok', 'tag_id' => array_values($bentrok !== [] ? $bentrok : $diminta)],
            actorUserId: (int) $pelapor->getKey(),
        );

        throw new TagIdBentrokException($errors);
    }

    private function periksaTetua(Domba $sire, Domba $dam, string $tanggalKawin): void
    {
        $galat = [];

        if ($sire->jenis_kelamin !== JenisKelamin::Jantan) {
            $galat['sire_id'][] = 'sire_id harus individu berjenis kelamin jantan.';
        }
        if ($dam->jenis_kelamin !== JenisKelamin::Betina) {
            $galat['dam_id'][] = 'dam_id harus individu berjenis kelamin betina.';
        }

        // non_aktif ditolak HANYA di sini; saat kelahiran dilaporkan induk yang sudah dinonaktifkan tetap sah.
        foreach (['sire_id' => $sire, 'dam_id' => $dam] as $kolom => $d) {
            if ($d->status_verifikasi === StatusVerifikasi::Pending) {
                $galat[$kolom][] = 'Domba belum diverifikasi admin.';
            }
            if ($d->status === StatusDomba::NonAktif) {
                $galat[$kolom][] = 'Domba berstatus non-aktif.';
            }
        }

        $kawin = AturanPerkawinan::tanggalKawinError(
            $tanggalKawin,
            $sire->tanggal_lahir?->format('Y-m-d'),
            $dam->tanggal_lahir?->format('Y-m-d'),
        );
        foreach ($kawin as $kolom => $pesan) {
            $galat[$kolom][] = $pesan;
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }
    }
}
