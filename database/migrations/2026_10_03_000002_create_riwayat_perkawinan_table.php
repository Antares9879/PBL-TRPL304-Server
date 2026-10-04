<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_perkawinan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sire_id');                // index, BUKAN unique: pejantan boleh kawin berkali-kali
            $table->unsignedBigInteger('dam_id');                 // index, BUKAN unique: induk boleh kawin berkali-kali
            $table->string('blok_kandang', 100)->nullable();      // label informasional
            $table->date('tanggal_kawin');
            $table->date('tanggal_kelahiran')->nullable();        // terisi saat kelahiran dilaporkan
            $table->string('kondisi_induk', 100)->nullable();     // terisi saat kelahiran dilaporkan
            $table->unsignedBigInteger('dilaporkan_oleh')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index('sire_id', 'idx_sire');
            $table->index('dam_id', 'idx_dam');

            $table->foreign('sire_id')->references('id')->on('domba');
            $table->foreign('dam_id')->references('id')->on('domba');
            $table->foreign('dilaporkan_oleh')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_perkawinan');
    }
};
