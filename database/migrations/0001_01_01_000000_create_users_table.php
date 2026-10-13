<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tahap 0 — PENGGANTI file bawaan Laravel (edit sebelum migrate pertama).
 * API-only + Sanctum token: tabel password_reset_tokens & sessions tidak dipakai.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 150);
            $table->string('email', 150)->unique();
            $table->string('password');                          // VARCHAR(255): hash bcrypt, bukan plaintext
            $table->enum('role', ['admin', 'peternak']);
            $table->string('kandang_tugas')->nullable();         // label bebas, informasional, tidak membatasi akses
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
