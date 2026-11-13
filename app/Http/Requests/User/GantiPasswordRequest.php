<?php

namespace App\Http\Requests\User;

use App\Http\Requests\User\Concerns\AturanPassword;
use Illuminate\Foundation\Http\FormRequest;

class GantiPasswordRequest extends FormRequest
{
    use AturanPassword;

    public function authorize(): bool
    {
        return true; // semua role terautentikasi, hanya untuk akun sendiri (diambil dari token)
    }

    public function rules(): array
    {
        return [
            'password_lama' => ['required', 'string'],
            'password_baru' => [...$this->aturanPasswordBaru(), 'different:password_lama'],
        ];
    }

    public function messages(): array
    {
        return [
            'password_lama.required' => 'Field wajib diisi: password_lama',
            'password_baru.required' => 'Field wajib diisi: password_baru',
            'password_baru.different' => 'Password baru harus berbeda dari password lama.',
        ];
    }
}
