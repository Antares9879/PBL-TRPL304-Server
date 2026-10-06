<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only (GRANT hanya SELECT, INSERT). Kolom waktu bernama `timestamp`
 * (sesuai skema), bukan created_at → model AuditLog: $timestamps = false.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->nullable(); // NULL = aksi sistem otomatis
            $table->string('action', 50);                            // create/update/delete/verify/login/login_failed/bulk_import
            $table->string('object_table', 50);
            $table->unsignedBigInteger('object_id')->nullable();
            $table->timestamp('timestamp')->useCurrent();
            $table->enum('result', ['success', 'failed']);
            $table->json('detail')->nullable();                      // disanitasi: tanpa password/hash/token

            $table->index('actor_user_id', 'idx_actor');
            $table->index(['object_table', 'object_id'], 'idx_object');

            $table->foreign('actor_user_id')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
