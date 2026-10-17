<?php

/**
 * Modul 7 — seluruh angka di sini ASUMSI TIM (disetujui di sesi perencanaan), bukan fakta dari klien/dosen.
 */
return [

    // Label dibandingkan pada F yang sudah dibulatkan `presisi_f` desimal (sama dengan kolom DECIMAL(6,5)).
    'presisi_f' => 5,
    'label' => [
        'aman_di_bawah' => 0.03125,   // F < 0,03125 → aman
        'berisiko_di_atas' => 0.0625, // F > 0,0625 → berisiko; di antaranya → waspada
    ],

    // F_normalized = min(F / f_maksimum, 1); 0,25 = keturunan saudara kandung.
    'f_maksimum_normalisasi' => 0.25,

    // Kepercayaan data per individu = pecahan slot leluhur yang diketahui pada N generasi (3 → 14 slot).
    // Pasangan memakai nilai yang LEBIH RENDAH dari keduanya.
    'kepercayaan' => [
        'generasi' => 3,
        'tinggi_minimal' => 0.9,
        'sedang_minimal' => 0.5,
    ],

    'performa' => [
        // Jendela umur (hari sejak tanggal_lahir) untuk entri "berat sapih"; ambil yang paling dekat acuan.
        'sapih_umur_min' => 90,
        'sapih_umur_maks' => 120,
        'sapih_umur_acuan' => 105,
        // Persentil per jenis kelamin hanya bermakna bila cukup individu; di bawah ini trait dianggap tidak tersedia.
        'minimal_individu_per_trait' => 10,
        'bobot_sapih' => 1.0,
        'bobot_jumlah_anak_induk' => 1.0,
        'bobot_jumlah_anak_pejantan' => 0.5, // sinyal tidak langsung → bobot lebih rendah
    ],

    'rekomendasi' => [
        'limit_default' => 20,
        'limit_maks' => 100,
    ],

    // Kunci lock yang melindungi recompute dari tumpang tindih (cache driver `database` → tabel cache_locks).
    'lock' => [
        'ttl_detik' => 900,
        'tunggu_detik' => 180,
    ],

    // Wajib ditampilkan klien (dokumen desain Modul 7). Dikirim di meta.batasan.
    'batasan' => [
        'Nilai F adalah estimasi berbasis silsilah yang tercatat, bukan hasil uji genetik molekuler.',
        'Silsilah yang dangkal atau tidak lengkap dapat membuat F tampak lebih rendah dari kemungkinan sebenarnya.',
        'Skor performa adalah indeks sederhana dari riwayat tercatat, bukan estimasi nilai genetik tervalidasi (EBV/BLUP).',
        'Skor performa pasangan dihitung dari performa kedua tetua, bukan prediksi performa keturunan.',
    ],
];
