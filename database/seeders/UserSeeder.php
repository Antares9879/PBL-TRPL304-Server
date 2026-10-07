<?php

namespace Database\Seeders;

use App\Enums\RoleUser;
use App\Enums\StatusUser;
use App\Models\User;
use Database\Seeders\Support\HanyaNonProduction;
use Illuminate\Database\Seeder;

/**
 * Akun uji: 1 admin + peternak. ABORT bila environment = production.
 * Password seragam hanya untuk lingkungan lokal/uji — jangan dipakai di server mana pun.
 */
class UserSeeder extends Seeder
{
    use HanyaNonProduction;

    private const PASSWORD_UJI = 'password';

    public function run(): void
    {
        $this->pastikanBukanProduction();

        $akun = [
            ['nama' => 'Admin Smart Breeding',     'email' => 'admin@smartbreeding.test',            'role' => RoleUser::Admin,    'kandang_tugas' => null,        'status' => StatusUser::Aktif],
            ['nama' => 'Peternak Kandang A',       'email' => 'peternak.a@smartbreeding.test',       'role' => RoleUser::Peternak, 'kandang_tugas' => 'Kandang A', 'status' => StatusUser::Aktif],
            ['nama' => 'Peternak Kandang B',       'email' => 'peternak.b@smartbreeding.test',       'role' => RoleUser::Peternak, 'kandang_tugas' => 'Kandang B', 'status' => StatusUser::Aktif],
            ['nama' => 'Peternak Kandang C',       'email' => 'peternak.c@smartbreeding.test',       'role' => RoleUser::Peternak, 'kandang_tugas' => 'Kandang C', 'status' => StatusUser::Aktif],
            // Akun nonaktif: untuk menguji penolakan login & pencabutan token
            ['nama' => 'Peternak Nonaktif',        'email' => 'peternak.nonaktif@smartbreeding.test', 'role' => RoleUser::Peternak, 'kandang_tugas' => 'Kandang D', 'status' => StatusUser::NonAktif],
        ];

        foreach ($akun as $data) {
            // role & status sengaja tidak fillable → di-set lewat forceFill. 'password' di-hash otomatis oleh cast.
            User::firstOrNew(['email' => $data['email']])
                ->forceFill($data + ['password' => self::PASSWORD_UJI])
                ->save();
        }

        $this->command?->info('UserSeeder: ' . count($akun) . ' akun uji (password: ' . self::PASSWORD_UJI . ').');
    }
}
