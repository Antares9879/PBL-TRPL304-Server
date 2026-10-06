<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 1 — tabel inti.
 * FK self (sire_id, dam_id) dibuat di sini.
 * FK riwayat_perkawinan_id SENGAJA belum dipasang (referensi melingkar) —
 * lihat migrasi add_fk_riwayat_perkawinan_to_domba_table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domba', function (Blueprint $table) {
            $table->id();
            $table->string('tag_id', 50)->nullable()->unique();   // NULL saat pending; MySQL mengizinkan banyak NULL pada UNIQUE
            $table->string('nama', 100)->nullable();
            $table->enum('jenis_kelamin', ['jantan', 'betina']);
            $table->date('tanggal_lahir')->nullable();
            $table->string('ras', 50)->nullable();                // label informasional
            $table->string('kandang', 100)->nullable();           // label informasional
            $table->enum('status', ['aktif', 'breeding_stock', 'non_aktif'])->default('aktif');
            $table->enum('sumber_entri', ['admin', 'peternak', 'kelahiran_tercatat']);
            $table->enum('status_verifikasi', ['pending', 'terverifikasi'])->default('pending');
            $table->boolean('is_foundation_stock')->default(false); // true = sire/dam NULL disengaja, bukan data hilang
            $table->unsignedBigInteger('sire_id')->nullable();
            $table->unsignedBigInteger('dam_id')->nullable();
            $table->unsignedBigInteger('riwayat_perkawinan_id')->nullable(); // FK menyusul
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index('sire_id', 'idx_sire');
            $table->index('dam_id', 'idx_dam');
            $table->index('riwayat_perkawinan_id', 'idx_riwayat_perkawinan');

            $table->foreign('sire_id')->references('id')->on('domba');
            $table->foreign('dam_id')->references('id')->on('domba');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domba');
    }
};
