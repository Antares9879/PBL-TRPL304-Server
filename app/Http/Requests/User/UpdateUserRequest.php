<?php

namespace App\Http\Requests\User;

use App\Enums\RoleUser;
use App\Enums\StatusUser;
use App\Support\AturanUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Field tak dikenal ditolak 422 (kontrak), termasuk `password` (pesan khusus). Konsekuensi: klien tidak boleh
 * mengirim balik objek respons utuh (id, jumlah_entri, created_at, ...) — hanya kolom yang diubah.
 * Gaya klasik (hook after()), bukan Attribute #[FailOnUnknownFields] seperti UpdateDombaRequest.
 */
class UpdateUserRequest extends FormRequest
{
    public const FIELD_BOLEH = ['nama', 'email', 'role', 'kandang_tugas', 'status'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => AturanUser::normalisasiEmail($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'role' => ['sometimes', 'required', Rule::enum(RoleUser::class)],
            'status' => ['sometimes', 'required', Rule::enum(StatusUser::class)],
            'kandang_tugas' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $kunci = array_keys($this->all());

                foreach ($kunci as $k) {
                    if ($k === 'password') {
                        $validator->errors()->add('password', 'Password tidak dapat diubah di sini. Gunakan POST /users/{id}/reset-password.');
                    } elseif (! in_array($k, self::FIELD_BOLEH, true)) {
                        $validator->errors()->add((string) $k, 'Field tidak dikenal.');
                    }
                }

                if (array_intersect($kunci, self::FIELD_BOLEH) === [] && $validator->errors()->isEmpty()) {
                    $validator->errors()->add('payload', 'Tidak ada data valid untuk diperbarui.');
                }
            },
        ];
    }

    /** @return array<string,mixed> */
    public function perubahan(): array
    {
        return $this->safe()->only(self::FIELD_BOLEH);
    }
}
