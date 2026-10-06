<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only (GRANT hanya SELECT, INSERT) → hanya created_at, tanpa updated_at.
 * Model PerformaDomba wajib: const UPDATED_AT = null;
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performa_domba', function (Blueprint $table) {
            $table->id();
            $table->char('client_uuid', 36)->nullable()->unique(); // idempotency sync offline; NULL = entri buatan server
            $table->unsignedBigInteger('domba_id');
            $table->date('tanggal_catat');
            $table->decimal('berat', 6, 2)->nullable();
            $table->decimal('bcs_score', 3, 1)->nullable();        // informasional, tidak dipakai di Skor Performa
            $table->text('catatan_kesehatan')->nullable();
            $table->unsignedBigInteger('dicatat_oleh');
            $table->timestamp('created_at')->useCurrent();

            $table->index('domba_id', 'idx_domba');

            $table->foreign('domba_id')->references('id')->on('domba');
            $table->foreign('dicatat_oleh')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performa_domba');
    }
};
