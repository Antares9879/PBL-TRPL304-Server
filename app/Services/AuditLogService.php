<?php

namespace App\Services;

use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\CursorPaginator;

/**
 * Pembacaan audit log (read-only). Penulisan tetap hanya lewat AuditLogger.
 */
class AuditLogService
{
    /**
     * Daftar audit log terbaru dulu (id DESC) dalam rentang tanggal inklusif.
     *
     * Batas tanggal (awal hari WIB) dikonversi ke zona waktu aplikasi karena kolom `timestamp`
     * dibaca Laravel dalam zona waktu aplikasi. Ujung atas memakai `<` awal hari berikutnya.
     *
     * @param  array{action?: string, object_table?: string, actor_user_id?: int, result?: string}  $filter
     */
    public function daftar(array $filter, CarbonImmutable $dari, CarbonImmutable $sampai, int $limit): CursorPaginator
    {
        $zonaAplikasi = (string) config('app.timezone');
        $batasBawah = $dari->startOfDay()->setTimezone($zonaAplikasi)->format('Y-m-d H:i:s');
        $batasAtas = $sampai->startOfDay()->addDay()->setTimezone($zonaAplikasi)->format('Y-m-d H:i:s');

        $query = AuditLog::query()
            ->with('actor:id,nama,email')
            ->where('timestamp', '>=', $batasBawah)
            ->where('timestamp', '<', $batasAtas);

        foreach (['action', 'object_table', 'actor_user_id', 'result'] as $kolom) {
            if (isset($filter[$kolom])) {
                $query->where($kolom, $filter[$kolom]);
            }
        }

        return $query->orderByDesc('id')->cursorPaginate($limit);
    }
}
