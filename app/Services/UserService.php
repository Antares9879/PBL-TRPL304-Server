<?php

namespace App\Services;

use App\Enums\RoleUser;
use App\Enums\StatusUser;
use App\Exceptions\AdminTerakhirException;
use App\Exceptions\AksiDiriSendiriDitolakException;
use App\Models\User;
use App\Queries\UserEntriQuery;
use App\Support\AturanUser;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Modul 8 — manajemen pengguna.
 *  - Akun tidak pernah dihapus (akun app tanpa DELETE pada users): penonaktifan lewat status.
 *  - Penonaktifan + pencabutan token dalam SATU transaksi. Mengganti/mereset password mencabut token.
 *  - Invarian "≥ 1 admin aktif": seluruh admin aktif dikunci (lockForUpdate, urut id) sebelum keputusan, supaya dua admin
 *    yang saling menonaktifkan tidak sama-sama lolos. Dievaluasi pada perubahan NYATA (diff), bukan keberadaan field.
 *  - Audit: sukses di dalam transaksi; penolakan lockout di LUAR transaksi (result=failed). Tanpa nilai password.
 */
class UserService
{
    public function __construct(private readonly UserEntriQuery $entri) {}

    /** @param  array{role?:string, status?:string, search?:string}  $filter */
    public function daftar(array $filter, int $limit): CursorPaginator
    {
        $q = User::query();

        if (isset($filter['role'])) {
            $q->where('role', $filter['role']);
        }
        if (isset($filter['status'])) {
            $q->where('status', $filter['status']);
        }
        if (isset($filter['search'])) {
            $like = '%'.AturanUser::escapeLike($filter['search']).'%';
            $q->where(fn ($w) => $w->where('nama', 'like', $like)->orWhere('email', 'like', $like));
        }

        $halaman = $q->orderBy('id')->cursorPaginate($limit);
        $this->lampirkanEntri($halaman->items());

        return $halaman;
    }

    /** @param  iterable<User>  $users */
    public function lampirkanEntri(iterable $users): void
    {
        $daftar = [];
        foreach ($users as $u) {
            $daftar[(int) $u->getKey()] = $u;
        }

        $hitung = $this->entri->hitung(array_keys($daftar));
        foreach ($daftar as $id => $u) {
            $u->setAttribute('rincian_entri', $hitung[$id] ?? UserEntriQuery::NOL);
        }
    }

    /** @param  array{nama:string, email:string, role:string, kandang_tugas?:?string, password:string}  $data */
    public function store(array $data, User $pelaku): User
    {
        try {
            return DB::transaction(function () use ($data, $pelaku): User {
                $user = new User([
                    'nama' => $data['nama'],
                    'email' => $data['email'],
                    'password' => $data['password'], // di-hash oleh cast `hashed`
                    'kandang_tugas' => $data['kandang_tugas'] ?? null,
                ]);
                // role & status tidak fillable: selalu diatur di sini, tidak pernah dari payload.
                $user->role = RoleUser::from($data['role']);
                $user->status = StatusUser::Aktif;
                $user->save();

                AuditLogger::log(
                    action: 'create',
                    objectTable: 'users',
                    objectId: (int) $user->getKey(),
                    result: 'success',
                    detail: ['nama' => $user->nama, 'email' => $user->email, 'role' => $user->role->value, 'kandang_tugas' => $user->kandang_tugas],
                    actorUserId: (int) $pelaku->getKey(),
                );

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Balapan: dua POST dengan email sama lolos validasi; diputuskan unique index.
            throw ValidationException::withMessages(['email' => ['Email sudah digunakan.']]);
        }
    }

    /**
     * @param  array<string,mixed>  $perubahan  subset dari nama, email, role, kandang_tugas, status
     *
     * @throws AdminTerakhirException
     * @throws AksiDiriSendiriDitolakException
     */
    public function ubah(User $target, array $perubahan, User $pelaku): User
    {
        $id = (int) $target->getKey();

        try {
            // 3 percobaan: deadlock antar-admin yang mengunci himpunan sama diulang otomatis oleh Laravel.
            return DB::transaction(fn (): User => $this->ubahDiBawahKunci($id, $perubahan, $pelaku), 3);
        } catch (AdminTerakhirException|AksiDiriSendiriDitolakException $e) {
            AuditLogger::log(
                action: 'update',
                objectTable: 'users',
                objectId: $id,
                result: 'failed',
                detail: [
                    'alasan' => $e instanceof AdminTerakhirException ? 'admin_terakhir' : 'diri_sendiri',
                    'diminta' => Arr::only($perubahan, ['role', 'status']),
                ],
                actorUserId: (int) $pelaku->getKey(),
            );

            throw $e;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => ['Email sudah digunakan.']]);
        }
    }

    /** Admin menetapkan password baru untuk akun LAIN; semua token akun itu dicabut. */
    public function aturUlangPassword(User $target, string $password, User $pelaku): void
    {
        if ((int) $target->getKey() === (int) $pelaku->getKey()) {
            throw ValidationException::withMessages(['password' => ['Gunakan ganti password mandiri untuk akun Anda sendiri.']]);
        }

        DB::transaction(function () use ($target, $password, $pelaku): void {
            $user = User::query()->lockForUpdate()->findOrFail($target->getKey());
            $user->password = $password;
            $user->save();
            $user->tokens()->delete();

            AuditLogger::log(
                action: 'reset_password',
                objectTable: 'users',
                objectId: (int) $user->getKey(),
                result: 'success',
                detail: ['password_diubah' => true],
                actorUserId: (int) $pelaku->getKey(),
            );
        });
    }

    /** Pengguna mengganti password sendiri; token LAIN dicabut, token yang sedang dipakai tetap hidup. */
    public function gantiPassword(User $user, string $lama, string $baru): void
    {
        $id = (int) $user->getKey();

        if (! Hash::check($lama, $user->password)) {
            AuditLogger::log(
                action: 'change_password',
                objectTable: 'users',
                objectId: $id,
                result: 'failed',
                detail: ['alasan' => 'password_lama_salah'],
                actorUserId: $id,
            );

            throw ValidationException::withMessages(['password_lama' => ['Password lama tidak sesuai.']]);
        }

        DB::transaction(function () use ($user, $baru, $id): void {
            $user->password = $baru;
            $user->save();

            $tokenSaatIni = $user->currentAccessToken()?->id;
            $user->tokens()
                ->when($tokenSaatIni !== null, fn ($q) => $q->where('id', '!=', $tokenSaatIni))
                ->delete();

            AuditLogger::log(
                action: 'change_password',
                objectTable: 'users',
                objectId: $id,
                result: 'success',
                detail: ['password_diubah' => true],
                actorUserId: $id,
            );
        });
    }

    // ------------------------------------------------------------------ internal

    /** @param  array<string,mixed>  $perubahan */
    private function ubahDiBawahKunci(int $id, array $perubahan, User $pelaku): User
    {
        // Kunci SEMUA admin aktif + target dalam satu query terurut id (urutan kunci konsisten → deadlock minimal).
        $terkunci = User::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('role', RoleUser::Admin->value)->where('status', StatusUser::Aktif->value))
                ->orWhere('id', $id))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (User $u): int => (int) $u->getKey());

        $target = $terkunci->get($id) ?? throw (new ModelNotFoundException)->setModel(User::class, [$id]);

        $sebelum = $this->snapshot($target);
        $sesudah = array_merge($sebelum, Arr::only($perubahan, array_keys($sebelum)));
        $selisih = AturanUser::selisih($sebelum, $sesudah);

        if ($selisih === []) {
            return $target; // tanpa perubahan nyata (mis. klien mengirim objek utuh): bukan update, tidak diaudit
        }

        if ((int) $pelaku->getKey() === $id) {
            $galat = AturanUser::galatDiriSendiri($sebelum, $sesudah);
            if ($galat !== []) {
                throw AksiDiriSendiriDitolakException::withMessages(array_map(static fn (string $m): array => [$m], $galat));
            }
        }

        if (AturanUser::mengurangiAdminAktif($sebelum, $sesudah)) {
            $adminLain = $terkunci->filter(fn (User $u): bool => (int) $u->getKey() !== $id && $u->isAdmin() && $u->isAktif())->count();
            if ($adminLain === 0) {
                throw new AdminTerakhirException;
            }
        }

        $target->fill(Arr::only($sesudah, ['nama', 'email', 'kandang_tugas']));
        $target->role = RoleUser::from($sesudah['role']);
        $target->status = StatusUser::from($sesudah['status']);
        $target->save();

        if ($sebelum['status'] === 'aktif' && $sesudah['status'] === 'non_aktif') {
            $target->tokens()->delete();
        }

        foreach (AturanUser::aksiAudit($selisih) as $aksi) {
            AuditLogger::log(
                action: $aksi,
                objectTable: 'users',
                objectId: $id,
                result: 'success',
                detail: $this->detailAudit($aksi, $selisih),
                actorUserId: (int) $pelaku->getKey(),
            );
        }

        return $target;
    }

    /** @return array{nama:string, email:string, kandang_tugas:?string, role:string, status:string} */
    private function snapshot(User $u): array
    {
        return [
            'nama' => $u->nama,
            'email' => $u->email,
            'kandang_tugas' => $u->kandang_tugas,
            'role' => $u->role->value,
            'status' => $u->status->value,
        ];
    }

    /**
     * @param  array<string,array{0:mixed,1:mixed}>  $selisih
     * @return array<string,mixed>
     */
    private function detailAudit(string $aksi, array $selisih): array
    {
        return match ($aksi) {
            'ubah_role' => ['role_lama' => $selisih['role'][0], 'role_baru' => $selisih['role'][1]],
            'activate', 'deactivate' => ['status_lama' => $selisih['status'][0], 'status_baru' => $selisih['status'][1]],
            default => ['kolom' => array_values(array_diff(array_keys($selisih), ['role', 'status']))],
        };
    }
}
