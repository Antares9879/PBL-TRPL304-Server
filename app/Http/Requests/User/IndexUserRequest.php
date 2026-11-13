<?php

namespace App\Http\Requests\User;

use App\Enums\RoleUser;
use App\Enums\StatusUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserRequest extends FormRequest
{
    public const LIMIT_DEFAULT = 20;

    public function authorize(): bool
    {
        return true; // pembatasan role di middleware role:admin
    }

    public function rules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:500'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
            'role' => ['nullable', Rule::enum(RoleUser::class)],
            'status' => ['nullable', Rule::enum(StatusUser::class)],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array{role?:string, status?:string, search?:string} */
    public function filter(): array
    {
        $filter = [];
        foreach (['role', 'status', 'search'] as $k) {
            if ($this->filled($k)) {
                $filter[$k] = (string) $this->input($k);
            }
        }

        return $filter;
    }

    public function limit(): int
    {
        return $this->filled('limit') ? (int) $this->input('limit') : self::LIMIT_DEFAULT;
    }
}
