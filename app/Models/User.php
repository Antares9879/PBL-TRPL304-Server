<?php

namespace App\Models;

use App\Enums\RoleUser;
use App\Enums\StatusUser;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory;

    /**
     * `role` dan `status` SENGAJA tidak ada di sini (mencegah mass assignment,
     * mis. peternak mengirim role: admin). Set eksplisit di Service.
     */
    protected $fillable = [
        'nama',
        'email',
        'password',
        'kandang_tugas',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role'     => RoleUser::class,
            'status'   => StatusUser::class,
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === RoleUser::Admin;
    }

    public function isAktif(): bool
    {
        return $this->status === StatusUser::Aktif;
    }
}
