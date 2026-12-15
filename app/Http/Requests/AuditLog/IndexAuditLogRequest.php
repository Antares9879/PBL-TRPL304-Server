<?php

namespace App\Http\Requests\AuditLog;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * GET /audit-log (admin saja, dijaga middleware role:admin + AuditLogPolicy::viewAny).
 *
 * Rentang tanggal dibaca dalam zona waktu operasional (WIB), inklusif di kedua ujung:
 *  - tanpa keduanya      → hari ini dan 6 hari sebelumnya (7 hari)
 *  - hanya tanggal_dari  → tanggal_sampai = hari ini
 *  - hanya tanggal_sampai→ tanggal_dari = tanggal_sampai − 6 hari
 * Rentang maksimal 90 hari agar query tetap ringan.
 */
class IndexAuditLogRequest extends FormRequest
{
    public const LIMIT_DEFAULT = 20;

    public const ZONA_WAKTU = 'Asia/Jakarta';

    public const HARI_DEFAULT = 7;

    public const MAKS_RENTANG_HARI = 90;

    public function authorize(): bool
    {
        return true; // pembatasan role di middleware role:admin dan Policy
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:500'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
            'tanggal_dari' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_sampai' => ['nullable', 'date_format:Y-m-d'],
            'action' => ['nullable', 'string', 'max:50'],
            'object_table' => ['nullable', 'string', 'max:50'],
            'actor_user_id' => ['nullable', 'integer', 'min:1'],
            'result' => ['nullable', 'in:success,failed,denied'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tanggal_dari.date_format' => 'tanggal_dari harus berformat YYYY-MM-DD.',
            'tanggal_sampai.date_format' => 'tanggal_sampai harus berformat YYYY-MM-DD.',
            'result.in' => 'result harus success, failed, atau denied.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['tanggal_dari', 'tanggal_sampai'])) {
                    return;
                }

                ['dari' => $dari, 'sampai' => $sampai] = $this->rentang();

                if ($dari->greaterThan($sampai)) {
                    $validator->errors()->add('tanggal_dari', 'tanggal_dari tidak boleh setelah tanggal_sampai.');

                    return;
                }

                if ($dari->diffInDays($sampai) + 1 > self::MAKS_RENTANG_HARI) {
                    $validator->errors()->add(
                        'tanggal_dari',
                        'Rentang tanggal maksimal '.self::MAKS_RENTANG_HARI.' hari.'
                    );
                }
            },
        ];
    }

    /**
     * Rentang tanggal efektif (awal hari, zona WIB) setelah default diterapkan.
     *
     * @return array{dari: CarbonImmutable, sampai: CarbonImmutable}
     */
    public function rentang(): array
    {
        $hariIni = CarbonImmutable::now(self::ZONA_WAKTU)->startOfDay();

        $sampai = $this->filled('tanggal_sampai')
            ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('tanggal_sampai'), self::ZONA_WAKTU)
            : $hariIni;

        $dari = $this->filled('tanggal_dari')
            ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('tanggal_dari'), self::ZONA_WAKTU)
            : $sampai->subDays(self::HARI_DEFAULT - 1);

        return ['dari' => $dari, 'sampai' => $sampai];
    }

    /**
     * @return array{action?: string, object_table?: string, actor_user_id?: int, result?: string}
     */
    public function filter(): array
    {
        $filter = [];
        foreach (['action', 'object_table', 'result'] as $kunci) {
            if ($this->filled($kunci)) {
                $filter[$kunci] = (string) $this->input($kunci);
            }
        }
        if ($this->filled('actor_user_id')) {
            $filter['actor_user_id'] = (int) $this->input('actor_user_id');
        }

        return $filter;
    }

    public function limit(): int
    {
        return $this->filled('limit') ? (int) $this->input('limit') : self::LIMIT_DEFAULT;
    }
}
