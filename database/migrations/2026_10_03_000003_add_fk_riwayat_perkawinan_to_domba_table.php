<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menutup referensi melingkar domba <-> riwayat_perkawinan.
 * Kolom & index idx_riwayat_perkawinan sudah dibuat di create_domba_table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domba', function (Blueprint $table) {
            $table->foreign('riwayat_perkawinan_id', 'fk_domba_riwayat_perkawinan')
                ->references('id')
                ->on('riwayat_perkawinan');
        });
    }

    public function down(): void
    {
        Schema::table('domba', function (Blueprint $table) {
            $table->dropForeign('fk_domba_riwayat_perkawinan');
        });
    }
};
