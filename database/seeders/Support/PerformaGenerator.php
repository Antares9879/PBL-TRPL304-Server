<?php

namespace Database\Seeders\Support;

use DateTimeImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Membangkitkan riwayat performa_domba dengan kelengkapan SENGAJA bervariasi:
 *  - ±20% individu tanpa data selain bobot lahir  → "data tidak cukup"
 *  - ±30% individu dengan 1–2 catatan             → minim
 *  - ±50% individu dengan catatan berkala         → lengkap (termasuk bobot sapih)
 * Murni PHP (tanpa database); seed tetap → reproducible.
 */
final class PerformaGenerator
{
    private const FAKTOR_RAS = ['Garut' => 1.00, 'Cross' => 1.08, 'Dorper' => 1.15, 'Texel' => 1.15];
    private const CATATAN_KESEHATAN = [
        'Diare ringan, sudah ditangani',
        'Cacingan, sudah diobati',
        'Pincang sementara',
        'Batuk pilek ringan',
        'Nafsu makan menurun',
    ];

    private Randomizer $rng;
    private DateTimeImmutable $acuan;

    /**
     * @param list<int> $userIds id user pencatat (wajib tidak kosong: dicatat_oleh NOT NULL)
     */
    public function __construct(
        private readonly array $userIds,
        private readonly int $seed = 20260930,
        private readonly string $tanggalAcuan = '2026-09-30',
        private readonly float $persenKosong = 0.20,
        private readonly float $persenMinim = 0.30,
        private readonly float $persenClientUuid = 0.40,
    ) {
    }

    /**
     * @param list<array<string,mixed>> $domba kolom: id, jenis_kelamin, tanggal_lahir, ras, status, sumber_entri, status_verifikasi, riwayat_perkawinan_id
     * @return list<array<string,mixed>> baris performa_domba (tanpa created_at → DEFAULT CURRENT_TIMESTAMP)
     */
    public function generate(array $domba): array
    {
        $this->rng = new Randomizer(new Mt19937($this->seed));
        $this->acuan = new DateTimeImmutable($this->tanggalAcuan);

        $anakPerRiwayat = [];
        foreach ($domba as $d) {
            if ($d['riwayat_perkawinan_id'] !== null) {
                $anakPerRiwayat[$d['riwayat_perkawinan_id']] = ($anakPerRiwayat[$d['riwayat_perkawinan_id']] ?? 0) + 1;
            }
        }

        $baris = [];
        foreach ($domba as $d) {
            $ukuranLitter = $d['riwayat_perkawinan_id'] !== null ? $anakPerRiwayat[$d['riwayat_perkawinan_id']] : 1;
            foreach ($this->untukSatuDomba($d, $ukuranLitter) as $b) {
                $baris[] = $b;
            }
        }

        return $baris;
    }

    /** @return list<array<string,mixed>> */
    private function untukSatuDomba(array $d, int $ukuranLitter): array
    {
        $lahir = new DateTimeImmutable($d['tanggal_lahir']);
        $umurSekarang = (int) $lahir->diff($this->acuan)->days;

        // Sistem baru dipakai ±1000 hari terakhir; individu non-aktif berhenti tercatat saat keluar dari kandang
        $umurMulai = max(1, $umurSekarang - 1000); // umur 0 hanya untuk bobot lahir otomatis (jalur kelahiran_tercatat)
        $umurAkhir = $umurSekarang;
        if ($d['status'] === 'non_aktif') {
            $umurAkhir = min($umurSekarang, $this->int(240, 1100));
        }

        $kualitas = 1 + ($this->u() + $this->u() + $this->u() - 1.5) * 0.16;      // ±24%, mendekati normal
        $bobotDewasa = ($d['jenis_kelamin'] === 'jantan' ? 52.0 : 38.0) * (self::FAKTOR_RAS[$d['ras']] ?? 1.0) * $kualitas;
        $bobotLahir = max(1.2, 3.9 - 0.6 * ($ukuranLitter - 1) - $this->u() * 1.3);

        $umurCatat = [];
        $adaBobotLahir = $d['sumber_entri'] === 'kelahiran_tercatat';
        if ($adaBobotLahir) {
            $umurCatat[] = 0; // dibuat otomatis sistem saat kelahiran dilaporkan (Modul 4)
        }

        if ($d['status_verifikasi'] !== 'pending') {
            $r = $this->u();
            if ($r < $this->persenKosong) {
                // tidak ada catatan tambahan
            } elseif ($r < $this->persenKosong + $this->persenMinim) {
                for ($i = $this->int(1, 2); $i > 0 && $umurAkhir > $umurMulai; $i--) {
                    $umurCatat[] = $this->int($umurMulai, $umurAkhir);
                }
            } else {
                $umur = $umurMulai;
                if ($umurMulai === 1 && $umurAkhir >= 120) {
                    $umur = $this->int(90, 120); // bobot sapih
                }
                $umur += $this->int(0, 30);
                while ($umur <= $umurAkhir && count($umurCatat) < 14) {
                    $umurCatat[] = $umur;
                    $umur += $this->int(45, 100);
                }
            }
        }

        $baris = [];
        foreach (array_unique($umurCatat) as $umur) {
            $berat = $umur === 0
                ? $bobotLahir
                : $bobotDewasa - ($bobotDewasa - $bobotLahir) * exp(-$umur / 200) * (1 + ($this->u() - 0.5) * 0.06);

            $baris[] = [
                'client_uuid'       => ($umur !== 0 && $this->u() < $this->persenClientUuid) ? $this->uuid() : null, // NULL = entri buatan server
                'domba_id'          => $d['id'],
                'tanggal_catat'     => $lahir->modify("+{$umur} days")->format('Y-m-d'),
                'berat'             => round(max($berat, 1.2), 2),
                'bcs_score'         => $this->u() < 0.6 ? $this->bcs() : null,
                'catatan_kesehatan' => $this->u() < 0.06 ? self::CATATAN_KESEHATAN[$this->int(0, count(self::CATATAN_KESEHATAN) - 1)] : null,
                'dicatat_oleh'      => $this->userIds[$this->int(0, count($this->userIds) - 1)],
            ];
        }

        return $baris;
    }

    private function bcs(): float
    {
        $nilai = 3.0 + ($this->u() + $this->u() - 1.0) * 1.5;

        return round(min(4.5, max(1.5, $nilai)) * 2) / 2; // kelipatan 0,5 → cocok DECIMAL(3,1)
    }

    private function uuid(): string
    {
        $b = $this->rng->getBytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    private function u(): float
    {
        return $this->rng->getInt(0, 999_999) / 1_000_000;
    }

    private function int(int $min, int $max): int
    {
        return $this->rng->getInt($min, $max);
    }
}
