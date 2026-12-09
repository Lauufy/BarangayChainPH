<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resident_number_counters', function (Blueprint $table): void {
            $table->unsignedSmallInteger('registration_year')->primary();
            $table->unsignedBigInteger('last_number');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE public.resident_number_counters ENABLE ROW LEVEL SECURITY');
        DB::statement('REVOKE ALL ON TABLE public.resident_number_counters FROM PUBLIC');

        foreach (['anon', 'authenticated'] as $role) {
            if (DB::table('pg_catalog.pg_roles')->where('rolname', $role)->exists()) {
                DB::statement("REVOKE ALL ON TABLE public.resident_number_counters FROM {$role}");
            }
        }
    }

    public function down(): void
    {
        if (DB::table('resident_number_counters')->exists()) {
            throw new RuntimeException('Retain the resident number counters to prevent reusing allocated numbers.');
        }

        Schema::dropIfExists('resident_number_counters');
    }
};
