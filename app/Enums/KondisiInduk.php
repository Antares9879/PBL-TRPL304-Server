<?php

namespace App\Enums;

/** Kondisi induk saat kelahiran dilaporkan (selaras factory & seeder; kolom riwayat_perkawinan.kondisi_induk VARCHAR(100)). */
enum KondisiInduk: string
{
    case Baik = 'baik';
    case Cukup = 'cukup';
    case Lemah = 'lemah';
}
