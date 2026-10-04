<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Composite PK (pasangan_id_1 = jantan, pasangan_id_2 = betina).
 * Bukan model Eloquent — diakses lewat Queries/KekerabatanCacheQuery (DB::table + upsert).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kekerabatan_cache', function (Blueprint $table) {
            $table->unsignedBigInteger('pasangan_id_1');
            $table->unsignedBigInteger('pasangan_id_2');
            $table->decimal('nilai_f', 6, 5);
            $table->enum('label_risiko', ['aman', 'waspada', 'berisiko']);
            $table->enum('tingkat_kepercayaan_data', ['rendah', 'sedang', 'tinggi']);
            $table->timestamp('terakhir_dihitung')->useCurrent();

            $table->primary(['pasangan_id_1', 'pasangan_id_2']);

            $table->foreign('pasangan_id_1')->references('id')->on('domba');
            $table->foreign('pasangan_id_2')->references('id')->on('domba');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kekerabatan_cache');
    }
};
