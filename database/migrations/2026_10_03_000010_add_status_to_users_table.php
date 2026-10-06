<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambah status akun pada tabel users (aktif / non_aktif).
 * Nilai enum mengikuti pola `domba.status`: penonaktifan, bukan hapus fisik
 * (akun app tidak punya DELETE pada users). Tidak perlu GRANT baru:
 * smartbreeding_app sudah punya SELECT, INSERT, UPDATE pada users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('status', ['aktif', 'non_aktif'])
                ->default('aktif')
                ->after('kandang_tugas');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
