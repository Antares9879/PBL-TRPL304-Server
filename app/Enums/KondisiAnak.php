<?php

namespace App\Enums;

/** Kondisi anak saat lahir (input laporan kelahiran; tidak disimpan sebagai kolom, diturunkan ke status domba). */
enum KondisiAnak: string
{
    case Hidup = 'hidup';
    case Mati = 'mati';
}
