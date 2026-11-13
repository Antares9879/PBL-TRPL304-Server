<?php

namespace App\Http\Requests\User;

use App\Http\Requests\User\Concerns\AturanPassword;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    use AturanPassword;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['password' => $this->aturanPasswordBaru()];
    }

    public function messages(): array
    {
        return ['password.required' => 'Field wajib diisi: password'];
    }
}
