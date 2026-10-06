<?php

namespace App\Enums;

enum ModeRekomendasi: string
{
    case Kekerabatan = 'kekerabatan'; // Mode 2: ranking berdasarkan F
    case Gabungan = 'gabungan';       // Mode 3: indeks gabungan F + skor performa
}
