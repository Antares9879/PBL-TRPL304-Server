<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_log', function (Blueprint $table) {
            $table->string('event_type', 60)->nullable()->after('actor_user_id');
            $table->string('route', 255)->nullable()->after('object_id');
            $table->string('method', 10)->nullable()->after('route');
            $table->unsignedSmallInteger('status_code')->nullable()->after('result');
            $table->string('request_id', 100)->nullable()->after('status_code');
            $table->string('ip_address', 45)->nullable()->after('request_id');
            $table->index('event_type', 'idx_event_type');
        });
        DB::statement("ALTER TABLE audit_log MODIFY result ENUM('success','failed','denied') NOT NULL");
    }

    public function down(): void
    {
        Schema::table('audit_log', function (Blueprint $table) {
            $table->dropIndex('idx_event_type');
            $table->dropColumn(['event_type', 'route', 'method', 'status_code', 'request_id', 'ip_address']);
        });
        DB::statement("ALTER TABLE audit_log MODIFY result ENUM('success','failed') NOT NULL");
    }
};
