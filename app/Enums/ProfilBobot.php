<?php

namespace App\Enums;

/**
 * Profil bobot Indeks Gabungan:
 * Indeks = (w1 × (1 − F_normalized)) + (w2 × Skor_performa_pasangan), w1 + w2 = 1.
 */
enum ProfilBobot: string
{
    case Konservatif = 'konservatif';
    case Seimbang = 'seimbang';
    case FokusMutu = 'fokus_mutu';

    /** w1 — bobot komponen kekerabatan (1 − F_normalized). */
    public function bobotKekerabatan(): float
    {
        return match ($this) {
            self::Konservatif => 0.7,
            self::Seimbang    => 0.5,
            self::FokusMutu   => 0.3,
        };
    }

    /** w2 — bobot komponen skor performa pasangan. */
    public function bobotPerforma(): float
    {
        return 1.0 - $this->bobotKekerabatan();
    }
}
