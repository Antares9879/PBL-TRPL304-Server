<?php

namespace App\Http\Requests\User;

use App\Enums\RoleUser;
use App\Http\Requests\User\Concerns\AturanPassword;
use App\Support\AturanUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `status` TIDAK diterima: akun baru selalu aktif (di-set UserService). */
class StoreUserRequest extends FormRequest
{
    use AturanPassword;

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
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'role' => ['required', Rule::enum(RoleUser::class)],
            'kandang_tugas' => ['nullable', 'string', 'max:255'],
            'password' => $this->aturanPasswordBaru(),
        ];
    }

    public function messages(): array
    {
        return [
            'nama.required' => 'Field wajib diisi: nama',
            'email.required' => 'Field wajib diisi: email',
            'role.required' => 'Field wajib diisi: role',
            'password.required' => 'Field wajib diisi: password',
            'email.unique' => 'Email sudah digunakan.',
        ];
    }
}
