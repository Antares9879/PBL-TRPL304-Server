<?php

namespace App\Enums;

/**
 * Kelengkapan tetua SATU individu (bukan agregat pohon), dihitung dari kolom sire_id/dam_id/is_foundation_stock miliknya.
 * foundation hanya bila kedua tetua NULL dan flag true; NULL tanpa flag = data hilang (tidak_diketahui).
 */
enum KelengkapanSilsilah: string
{
    case Lengkap = 'lengkap';
    case Sebagian = 'sebagian';
    case TidakDiketahui = 'tidak_diketahui';
    case Foundation = 'foundation';

    public static function dari(?int $sireId, ?int $damId, bool $foundation): self
    {
        return match (true) {
            $sireId !== null && $damId !== null => self::Lengkap,
            $sireId !== null || $damId !== null => self::Sebagian,
            $foundation => self::Foundation,
            default => self::TidakDiketahui,
        };
    }
}
