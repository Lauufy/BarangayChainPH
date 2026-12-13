<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Only Laravel should access these records. Plain PostgreSQL lacks Supabase roles.
        $roles = ['PUBLIC'];
        foreach (['anon', 'authenticated'] as $role) {
            if (DB::table('pg_catalog.pg_roles')->where('rolname', $role)->exists()) {
                $roles[] = $role;
            }
        }
        $grantees = implode(', ', $roles);

        foreach (['data_subject_requests', 'permit_revisions'] as $table) {
            Rls::enable($table);
            DB::statement("REVOKE ALL ON TABLE public.{$table} FROM {$grantees}");
            DB::statement("REVOKE ALL ON SEQUENCE public.{$table}_id_seq FROM {$grantees}");
        }
    }

    // Rolling back application code must not reopen access to private records.
    public function down(): void {}
};
