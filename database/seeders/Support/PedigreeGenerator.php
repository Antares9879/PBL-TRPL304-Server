<?php

namespace Database\Seeders\Support;

use DateTimeImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Membangkitkan silsilah simulasi (domba + riwayat_perkawinan) per generasi.
 * Murni PHP, tanpa akses database: hasilnya berupa array baris siap insert.
 *
 * Reproducible: seluruh keacakan berasal dari Randomizer(Mt19937($seed)) milik instance ini,
 * tidak menyentuh mt_rand()/rand() global. Tanggal dihitung relatif terhadap $tanggalAcuan
 * (tetap, bukan now()) sehingga struktur data identik antar anggota tim.
 *
 * Sengaja dibuat TIDAK bersih (konvensi bagian 8):
 *  - rasio pejantan:induk timpang + pejantan "favorit" (distribusi miring) → saudara tiri/sepupu muncul
 *  - sebagian kecil kawin sedarah (saudara kandung, induk×anak) → F > 0 untuk uji threshold
 *  - foundation stock (sire/dam NULL + flag) berbeda dari data hilang (sire/dam NULL tanpa flag)
 *  - kelahiran kembar/triplet, entri manual tanpa riwayat, entri pending di generasi termuda
 */
final class PedigreeGenerator
{
    private const SPASI_GENERASI_HARI = 630;
    private const MASA_BUNTING_HARI = 150;
    private const UMUR_MIN_KAWIN_HARI = 300;

    private Randomizer $rng;
    private DateTimeImmutable $acuan;

    /** @var array<int, array<string, mixed>> baris domba (kolom tabel) per id */
    private array $domba = [];
    /** @var array<int, array{gen:int, hari:int}> metadata internal (hari = umur dalam hari terhadap acuan) */
    private array $meta = [];
    /** @var array<int, array<string, mixed>> */
    private array $riwayat = [];
    /** @var array<int, list<int>> */
    private array $idDombaPerGenerasi = [];
    /** @var array<int, list<int>> */
    private array $idRiwayatPerGenerasi = [];
    /** @var array<int, int> id pejantan => jumlah kelahiran yang dia hasilkan */
    private array $jumlahSiring = [];
    private int $idDombaBerikut = 1;
    private int $idRiwayatBerikut = 1;

    /**
     * @param list<int> $ukuranGenerasi jumlah individu per generasi (indeks 0 = foundation awal)
     * @param int $indukPerPejantan     rasio timpang: ±1 pejantan aktif per N induk
     * @param list<int> $pelaporIds     id user untuk riwayat_perkawinan.dilaporkan_oleh (kosong → NULL)
     */
    public function __construct(
        private readonly int $seed = 20260930,
        private readonly array $ukuranGenerasi = [260, 420, 450, 450, 420],
        private readonly int $indukPerPejantan = 8,
        private readonly float $persenFoundationGen0 = 0.85,
        private readonly int $foundationMasukPerGenerasi = 12,
        private readonly float $persenKembar = 0.25,
        private readonly float $persenKembar3 = 0.03,
        private readonly float $persenEntriManual = 0.15,
        private readonly float $persenSilsilahHilang = 0.40,
        private readonly float $persenPending = 0.25,
        private readonly string $tanggalAcuan = '2026-09-30',
        private readonly array $pelaporIds = [],
    ) {
    }

    /**
     * @return array{generasi: list<array{riwayat: list<array<string,mixed>>, domba: list<array<string,mixed>>}>, ringkasan: array<string,int>}
     *   Urutan generasi = urutan insert yang aman terhadap FK (induk selalu di generasi lebih awal).
     */
    public function generate(): array
    {
        $this->reset();
        $jumlahGenerasi = count($this->ukuranGenerasi);

        for ($g = 0; $g < $jumlahGenerasi; $g++) {
            $g === 0 ? $this->buatFounderAwal() : $this->buatGenerasi($g, $jumlahGenerasi);
        }

        $this->tetapkanStatus();

        $generasi = [];
        foreach ($this->idDombaPerGenerasi as $g => $idDomba) {
            $generasi[] = [
                'riwayat' => array_map(fn (int $id) => $this->riwayat[$id], $this->idRiwayatPerGenerasi[$g] ?? []),
                'domba'   => array_map(fn (int $id) => $this->domba[$id], $idDomba),
            ];
        }

        return ['generasi' => $generasi, 'ringkasan' => $this->ringkasan()];
    }

    private function reset(): void
    {
        $this->rng = new Randomizer(new Mt19937($this->seed));
        $this->acuan = new DateTimeImmutable($this->tanggalAcuan);
        $this->domba = $this->meta = $this->riwayat = [];
        $this->idDombaPerGenerasi = $this->idRiwayatPerGenerasi = $this->jumlahSiring = [];
        $this->idDombaBerikut = $this->idRiwayatBerikut = 1;
    }

    // ------------------------------------------------------------------ generasi

    private function buatFounderAwal(): void
    {
        $dasar = $this->hariDasar(0);
        $ids = [];

        for ($i = 0; $i < $this->ukuranGenerasi[0]; $i++) {
            // sisanya NULL TANPA flag = data hilang sungguhan
            $foundation = $this->chance($this->persenFoundationGen0);
            $ids[] = $this->tambahDomba(
                sex: $this->chance(0.55) ? 'betina' : 'jantan',
                ras: $this->pilihRas(),
                hari: $dasar + $this->int(-180, 180),
                gen: 0,
                sumber: 'admin',
                foundation: $foundation,
            );
        }

        $this->idDombaPerGenerasi[0] = $ids;
    }

    private function buatGenerasi(int $g, int $jumlahGenerasi): void
    {
        $dasar = $this->hariDasar($g);
        $ids = [];
        $idRiwayat = [];

        // Ternak baru dari luar (foundation stock yang masuk di generasi ini)
        for ($i = 0; $i < $this->foundationMasukPerGenerasi; $i++) {
            $ids[] = $this->tambahDomba(
                sex: $this->chance(0.6) ? 'betina' : 'jantan',
                ras: $this->pilihRas(),
                hari: $dasar + $this->int(-180, 180),
                gen: $g,
                sumber: 'admin',
                foundation: true,
            );
        }

        // Kolam tetua: generasi sebelumnya + (bila ada) dua generasi sebelumnya → kedalaman silsilah bervariasi
        $kolam = $this->idDombaPerGenerasi[$g - 1];
        if ($g >= 2) {
            $kolam = array_merge($kolam, $this->idDombaPerGenerasi[$g - 2]);
        }
        $kolamInduk = array_values(array_filter($kolam, fn (int $id) => $this->domba[$id]['jenis_kelamin'] === 'betina'));
        $kolamJantan = array_values(array_filter($kolam, fn (int $id) => $this->domba[$id]['jenis_kelamin'] === 'jantan'));

        // Pejantan aktif: jumlahnya sengaja sedikit (rasio timpang)
        $jumlahPejantan = min(count($kolamJantan), max(3, (int) ceil(count($kolamInduk) / $this->indukPerPejantan)));
        $pejantanAktif = array_slice($this->rng->shuffleArray($kolamJantan), 0, $jumlahPejantan);

        $sisa = $this->ukuranGenerasi[$g] - $this->foundationMasukPerGenerasi;
        $pakaiInduk = [];

        while ($sisa > 0) {
            $ukuran = min($sisa, $this->ukuranLitter());
            $hariLahir = $dasar + $this->int(-90, 90);
            [$sireId, $damId] = $this->pilihPasangan($kolamInduk, $pejantanAktif, $hariLahir, $pakaiInduk);

            $pakaiInduk[$damId] = ($pakaiInduk[$damId] ?? 0) + 1;
            $this->jumlahSiring[$sireId] = ($this->jumlahSiring[$sireId] ?? 0) + 1;

            // Entri manual: silsilah diketik admin/peternak, TANPA baris riwayat_perkawinan
            $manual = $this->chance($this->persenEntriManual);
            $riwayatId = null;
            if (! $manual) {
                $riwayatId = $this->tambahRiwayat($sireId, $damId, $hariLahir);
                $idRiwayat[] = $riwayatId;
            }

            for ($k = 0; $k < $ukuran; $k++) {
                if ($manual) {
                    $sumber = $this->chance(0.7) ? 'admin' : 'peternak';
                    [$sire, $dam] = $this->mungkinHilang($sireId, $damId);
                } else {
                    $sumber = 'kelahiran_tercatat';
                    [$sire, $dam] = [$sireId, $damId];
                }

                $ids[] = $this->tambahDomba(
                    sex: $this->chance(0.5) ? 'jantan' : 'betina',
                    ras: $this->rasAnak($sireId, $damId),
                    hari: $hariLahir,
                    gen: $g,
                    sumber: $sumber,
                    sire: $sire,
                    dam: $dam,
                    riwayatId: $riwayatId,
                );
            }

            $sisa -= $ukuran;
        }

        // Entri pending hanya di generasi termuda (belum sempat diverifikasi admin)
        if ($g === $jumlahGenerasi - 1) {
            foreach ($ids as $id) {
                if ($this->meta[$id]['hari'] <= 150 && ! $this->domba[$id]['is_foundation_stock'] && $this->chance($this->persenPending)) {
                    $this->jadikanPending($id);
                }
            }
        }

        $this->idDombaPerGenerasi[$g] = $ids;
        $this->idRiwayatPerGenerasi[$g] = $idRiwayat;
    }

    /**
     * @param list<int> $induk
     * @param list<int> $pejantan
     * @param array<int,int> $pakaiInduk
     * @return array{0:int,1:int} [sireId, damId]
     */
    private function pilihPasangan(array $induk, array $pejantan, int $hariLahir, array $pakaiInduk): array
    {
        $umurMin = $hariLahir + self::MASA_BUNTING_HARI + self::UMUR_MIN_KAWIN_HARI;
        $cukupUmur = fn (int $id) => $this->meta[$id]['hari'] >= $umurMin;

        $indukLayak = array_values(array_filter($induk, fn (int $id) => $cukupUmur($id) && ($pakaiInduk[$id] ?? 0) < 2));
        if ($indukLayak === []) {
            $indukLayak = array_values(array_filter($induk, $cukupUmur));
        }
        if ($indukLayak === []) {
            $indukLayak = $induk;
        }

        $pejantanLayak = array_values(array_filter($pejantan, $cukupUmur));
        if ($pejantanLayak === []) {
            $pejantanLayak = $pejantan;
        }

        for ($i = 0; $i < 6; $i++) {
            $damId = $indukLayak[$this->int(0, count($indukLayak) - 1)];
            // r² → indeks kecil jauh lebih sering terpilih: sebagian pejantan "favorit"
            $r = $this->int(0, 999_999) / 1_000_000;
            $sireId = $pejantanLayak[(int) floor(count($pejantanLayak) * $r * $r)];

            // Kawin induk×anak biasanya dihindari peternak; sisakan 5% supaya kasus F=0,25 ada di data uji
            if (! $this->orangTuaAnak($sireId, $damId) || $this->chance(0.05)) {
                break;
            }
        }

        return [$sireId, $damId];
    }

    private function orangTuaAnak(int $sireId, int $damId): bool
    {
        return $this->domba[$sireId]['dam_id'] === $damId || $this->domba[$damId]['sire_id'] === $sireId;
    }

    /** @return array{0:?int,1:?int} */
    private function mungkinHilang(int $sireId, int $damId): array
    {
        if (! $this->chance($this->persenSilsilahHilang)) {
            return [$sireId, $damId];
        }

        $r = $this->int(1, 10);

        return match (true) {
            $r <= 4 => [null, $damId],
            $r <= 8 => [$sireId, null],
            default => [null, null],
        };
    }

    private function jadikanPending(int $id): void
    {
        $this->domba[$id]['status_verifikasi'] = 'pending';
        $this->domba[$id]['tag_id'] = null;

        // Entri peternak tidak boleh menyertakan sire/dam (StoreDombaRequest); jalur kelahiran_tercatat tetap otomatis dari riwayat
        if ($this->domba[$id]['sumber_entri'] !== 'kelahiran_tercatat') {
            $this->domba[$id]['sumber_entri'] = 'peternak';
            $this->domba[$id]['sire_id'] = null;
            $this->domba[$id]['dam_id'] = null;
        }
    }

    // ------------------------------------------------------------------ status

    /** Status sesuai kondisi pada tanggal acuan. Rasio jantan:betina breeding stock timpang. */
    private function tetapkanStatus(): void
    {
        foreach ($this->domba as $id => $row) {
            if ($row['status_verifikasi'] === 'pending') {
                continue; // pending selalu 'aktif'
            }

            $umur = $this->meta[$id]['hari'];
            if ($umur < 240) {
                continue; // belum dewasa
            }

            if ($row['jenis_kelamin'] === 'betina') {
                $peluang = $umur <= 2200 ? 0.93 : 0.20;
            } else {
                $peluang = (($this->jumlahSiring[$id] ?? 0) > 0 && $umur <= 2200) ? 0.60 : 0.04;
            }

            $this->domba[$id]['status'] = $this->chance($peluang) ? 'breeding_stock' : 'non_aktif';
        }
    }

    // ------------------------------------------------------------------ pembangun baris

    private function tambahDomba(
        string $sex,
        string $ras,
        int $hari,
        int $gen,
        string $sumber,
        ?int $sire = null,
        ?int $dam = null,
        ?int $riwayatId = null,
        bool $foundation = false,
    ): int {
        $id = $this->idDombaBerikut++;

        $this->domba[$id] = [
            'id'                    => $id,
            'tag_id'                => sprintf('DMB-%05d', $id),
            'nama'                  => null,
            'jenis_kelamin'         => $sex,
            'tanggal_lahir'         => $this->tanggal($hari),
            'ras'                   => $ras,
            'kandang'               => 'Kandang ' . chr(65 + $this->int(0, 5)),
            'status'                => 'aktif',
            'sumber_entri'          => $sumber,
            'status_verifikasi'     => 'terverifikasi',
            'is_foundation_stock'   => $foundation ? 1 : 0,
            'sire_id'               => $sire,
            'dam_id'                => $dam,
            'riwayat_perkawinan_id' => $riwayatId,
        ];
        $this->meta[$id] = ['gen' => $gen, 'hari' => $hari];

        return $id;
    }

    private function tambahRiwayat(int $sireId, int $damId, int $hariLahir): int
    {
        $id = $this->idRiwayatBerikut++;
        $r = $this->int(1, 100);

        $this->riwayat[$id] = [
            'id'                => $id,
            'sire_id'           => $sireId,
            'dam_id'            => $damId,
            'blok_kandang'      => $this->chance(0.7) ? 'Blok ' . $this->int(1, 4) : null,
            'tanggal_kawin'     => $this->tanggal($hariLahir + self::MASA_BUNTING_HARI),
            'tanggal_kelahiran' => $this->tanggal($hariLahir),
            'kondisi_induk'     => $r <= 70 ? 'baik' : ($r <= 95 ? 'cukup' : 'lemah'),
            'dilaporkan_oleh'   => $this->pelaporIds === [] ? null : $this->pelaporIds[$this->int(0, count($this->pelaporIds) - 1)],
        ];

        return $id;
    }

    // ------------------------------------------------------------------ util

    private function hariDasar(int $g): int
    {
        return (count($this->ukuranGenerasi) - 1 - $g) * self::SPASI_GENERASI_HARI + 220;
    }

    private function tanggal(int $hariLalu): string
    {
        return $this->acuan->modify("-{$hariLalu} days")->format('Y-m-d');
    }

    private function ukuranLitter(): int
    {
        return match (true) {
            $this->chance($this->persenKembar3) => 3,
            $this->chance($this->persenKembar)  => 2,
            default                              => 1,
        };
    }

    private function pilihRas(): string
    {
        $r = $this->int(1, 100);

        return match (true) {
            $r <= 40 => 'Garut',
            $r <= 65 => 'Cross',
            $r <= 90 => 'Dorper',
            default  => 'Texel',
        };
    }

    private function rasAnak(int $sireId, int $damId): string
    {
        $a = $this->domba[$sireId]['ras'];

        return $a === $this->domba[$damId]['ras'] ? $a : 'Cross';
    }

    private function int(int $min, int $max): int
    {
        return $this->rng->getInt($min, $max);
    }

    private function chance(float $p): bool
    {
        return $this->rng->getInt(0, 999_999) < (int) round($p * 1_000_000);
    }

    /** @return array<string,int> */
    private function ringkasan(): array
    {
        $r = [
            'domba' => count($this->domba), 'riwayat_perkawinan' => count($this->riwayat),
            'jantan' => 0, 'betina' => 0, 'breeding_stock' => 0, 'breeding_jantan' => 0, 'breeding_betina' => 0,
            'non_aktif' => 0, 'aktif' => 0, 'pending' => 0, 'foundation' => 0,
            'silsilah_hilang_tanpa_flag' => 0, 'entri_manual_tanpa_riwayat' => 0, 'kembar_atau_lebih' => 0,
        ];
        $anakPerRiwayat = [];

        foreach ($this->domba as $id => $d) {
            $r[$d['jenis_kelamin']]++;
            $r[$d['status']]++;
            $r['pending'] += $d['status_verifikasi'] === 'pending' ? 1 : 0;
            $r['foundation'] += $d['is_foundation_stock'];
            if ($d['status'] === 'breeding_stock') {
                $r['breeding_' . $d['jenis_kelamin']]++;
            }
            if (! $d['is_foundation_stock'] && ($d['sire_id'] === null || $d['dam_id'] === null)) {
                $r['silsilah_hilang_tanpa_flag']++;
            }
            // anak dari populasi internal (bukan foundation) yang dientri manual: tidak punya riwayat_perkawinan
            if ($this->meta[$id]['gen'] > 0 && ! $d['is_foundation_stock'] && $d['riwayat_perkawinan_id'] === null) {
                $r['entri_manual_tanpa_riwayat']++;
            }
            if ($d['riwayat_perkawinan_id'] !== null) {
                $anakPerRiwayat[$d['riwayat_perkawinan_id']] = ($anakPerRiwayat[$d['riwayat_perkawinan_id']] ?? 0) + 1;
            }
        }
        foreach ($anakPerRiwayat as $n) {
            $r['kembar_atau_lebih'] += $n >= 2 ? 1 : 0;
        }

        return $r;
    }
}
