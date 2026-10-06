<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skor_performa', function (Blueprint $table) {
            $table->unsignedBigInteger('domba_id')->primary();
            $table->decimal('skor_performa', 5, 4)->nullable();    // 0–1; NULL bila status_data = tidak_cukup
            $table->enum('status_data', ['cukup', 'tidak_cukup']);
            $table->enum('catatan_agregasi', ['langsung', 'tidak_langsung'])->nullable();
            $table->timestamp('terakhir_dihitung')->useCurrent();

            $table->foreign('domba_id')->references('id')->on('domba');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skor_performa');
    }
};
