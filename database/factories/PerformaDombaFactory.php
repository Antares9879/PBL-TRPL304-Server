<?php

namespace Database\Factories;

use App\Models\Domba;
use App\Models\PerformaDomba;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: satu penimbangan entri-server (client_uuid NULL) 1 hari–12 bulan lalu untuk domba dewasa baru.
 * Tanggal ini aman terhadap umur default DombaFactory; bila memakai domba dengan tanggal_lahir lain
 * (mis. ->muda()), set tanggal_catat sendiri.
 *
 * Tabel append-only: factory hanya membuat (create), tidak ada update/delete lewat model.
 * Relasi: ->for($domba) bekerja langsung; pencatat harus eksplisit: ->for($user, 'pencatat').
 *
 * @extends Factory<PerformaDomba>
 */
class PerformaDombaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_uuid'       => null,
            'domba_id'          => Domba::factory(),
            'tanggal_catat'     => fake()->dateTimeBetween('-12 months', '-1 day')->format('Y-m-d'),
            'berat'             => fake()->randomFloat(2, 20, 60),
            'bcs_score'         => fake()->optional(0.6)->randomElement([1.5, 2.0, 2.5, 3.0, 3.5, 4.0, 4.5]),
            'catatan_kesehatan' => null,
            'dicatat_oleh'      => User::factory(),
        ];
    }

    /** Entri hasil sinkronisasi offline dari aplikasi mobile (punya client_uuid untuk idempotency). */
    public function dariKlien(): static
    {
        return $this->state(fn () => ['client_uuid' => fake()->uuid()]);
    }

    /** Bobot lahir (1,5–4,5 kg). Atur tanggal_catat = tanggal_lahir domba sendiri. */
    public function bobotLahir(): static
    {
        return $this->state(fn () => ['berat' => fake()->randomFloat(2, 1.5, 4.5)]);
    }
}
