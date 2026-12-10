<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['employee_profiles', 'tickets'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->foreignId('user_id')->nullable()->change());
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = ['employee_profiles', 'tickets'];
        foreach ($tables as $tableName) {
            if (DB::table($tableName)->whereNull('user_id')->exists()) {
                throw new RuntimeException('Detached employee profiles and tickets must be retained.');
            }
        }

        foreach ($tables as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->foreignId('user_id')->nullable(false)->change());
        }
    }
};
