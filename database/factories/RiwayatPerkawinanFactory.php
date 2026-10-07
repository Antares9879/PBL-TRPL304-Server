<?php

namespace Database\Factories;

use App\Models\Domba;
use App\Models\RiwayatPerkawinan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Default: perkawinan 6–14 bulan lalu, BELUM melahirkan (tanggal_kelahiran, kondisi_induk, dilaporkan_oleh NULL).
 * Pejantan & induk dibuat otomatis (dewasa, terverifikasi); ganti dengan
 * RiwayatPerkawinan::factory()->for($sire, 'sire')->for($dam, 'dam').
 *
 * @extends Factory<RiwayatPerkawinan>
 */
class RiwayatPerkawinanFactory extends Factory
{
    private const MASA_BUNTING_HARI = 150;

    public function definition(): array
    {
        return [
            'sire_id'           => Domba::factory()->jantan(),
            'dam_id'            => Domba::factory()->betina(),
            'blok_kandang'      => fake()->optional(0.7)->randomElement(['Blok 1', 'Blok 2', 'Blok 3', 'Blok 4']),
            'tanggal_kawin'     => fake()->dateTimeBetween('-14 months', '-6 months')->format('Y-m-d'),
            'tanggal_kelahiran' => null,
            'kondisi_induk'     => null,
            'dilaporkan_oleh'   => null,
        ];
    }

    /**
     * Kelahiran sudah dilaporkan: tanggal lahir = tanggal kawin + masa bunting, dilaporkan oleh peternak baru.
     *
     * Bila $tanggalKelahiran diberikan, tanggal_kawin ikut dihitung mundur (lahir − masa bunting) sehingga
     * keduanya selalu konsisten. Jangan mengatur tanggal_kawin lewat create([...]) bersama state ini:
     * override create() dijalankan SETELAH state, jadi tanggal_kelahiran sudah terlanjur dihitung dari tanggal acak.
     * Urutan yang aman: ->state(['tanggal_kawin' => ...])->sudahMelahirkan(), atau sudahMelahirkan('2026-03-04').
     */
    public function sudahMelahirkan(DateTimeInterface|string|null $tanggalKelahiran = null): static
    {
        return $this->state(function (array $atribut) use ($tanggalKelahiran) {
            $lahir = $tanggalKelahiran !== null
                ? Carbon::parse($tanggalKelahiran)
                : Carbon::parse($atribut['tanggal_kawin'])->addDays(self::MASA_BUNTING_HARI);

            $hasil = [
                'tanggal_kelahiran' => $lahir->format('Y-m-d'),
                'kondisi_induk'     => fake()->randomElement(['baik', 'cukup', 'lemah']),
                'dilaporkan_oleh'   => User::factory(),
            ];

            if ($tanggalKelahiran !== null) {
                $hasil['tanggal_kawin'] = $lahir->copy()->subDays(self::MASA_BUNTING_HARI)->format('Y-m-d');
            }

            return $hasil;
        });
    }

    public function dilaporkanOleh(User|int $user): static
    {
        return $this->state(fn () => [
            'dilaporkan_oleh' => $user instanceof User ? $user->getKey() : $user,
        ]);
    }
}
