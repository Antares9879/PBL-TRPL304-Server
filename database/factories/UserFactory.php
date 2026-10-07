<?php

namespace Database\Factories;

use App\Enums\RoleUser;
use App\Enums\StatusUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Menggantikan UserFactory bawaan (kolom bawaan seperti name/email_verified_at/remember_token
 * tidak ada di tabel users proyek ini). Default: peternak aktif.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Hash dihitung sekali per proses: bcrypt sengaja lambat, tidak perlu diulang di tiap factory. */
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'nama'          => fake()->name(),
            'email'         => fake()->unique()->userName() . '@smartbreeding.test',
            'password'      => static::$password ??= Hash::make('password'),
            'role'          => RoleUser::Peternak,
            'kandang_tugas' => 'Kandang ' . fake()->randomElement(['A', 'B', 'C', 'D', 'E', 'F']),
            'status'        => StatusUser::Aktif,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role'          => RoleUser::Admin,
            'kandang_tugas' => null,
        ]);
    }

    public function peternak(): static
    {
        return $this->state(fn () => ['role' => RoleUser::Peternak]);
    }

    public function nonaktif(): static
    {
        return $this->state(fn () => ['status' => StatusUser::NonAktif]);
    }
}
