<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('actor_reference', 100)->nullable()->after('user_role');
            $table->string('actor_name')->nullable()->after('actor_reference');
            $table->string('actor_type', 20)->nullable()->after('actor_name');
            $table->string('outcome', 20)->nullable()->after('action');
            $table->timestampTz('occurred_at_utc')->nullable()->after('created_at');
            $table->index(['actor_reference', 'occurred_at_utc'], 'audit_logs_actor_time_idx');
            $table->index('outcome');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_actor_time_idx');
            $table->dropIndex(['outcome']);
            $table->dropColumn(['actor_reference', 'actor_name', 'actor_type', 'outcome', 'occurred_at_utc']);
        });
    }
};
