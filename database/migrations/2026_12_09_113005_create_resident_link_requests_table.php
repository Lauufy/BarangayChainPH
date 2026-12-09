<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('citizen_profiles', function (Blueprint $table): void {
            $table->foreignId('superseded_by_profile_id')->nullable()->constrained('citizen_profiles');
        });

        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->text('approved_identity')->nullable();
        });

        Schema::create('resident_link_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('resident_id')->nullable()->constrained('citizen_profiles');
            $table->foreignId('verification_id')->nullable()->constrained('identity_verifications')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('pending');
            $table->string('rejection_reason', 32)->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'id']);
            $table->index(['status', 'id']);
        });

        DB::statement("CREATE UNIQUE INDEX resident_link_one_pending_per_account ON resident_link_requests (user_id) WHERE status = 'pending'");
        DB::statement("CREATE UNIQUE INDEX resident_link_one_approved_per_resident ON resident_link_requests (resident_id) WHERE status = 'approved'");

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE public.resident_link_requests ENABLE ROW LEVEL SECURITY');

            foreach (['anon', 'authenticated'] as $role) {
                if (DB::table('pg_roles')->where('rolname', $role)->exists()) {
                    DB::statement("REVOKE ALL ON TABLE public.resident_link_requests FROM {$role}");
                    DB::statement("REVOKE ALL ON SEQUENCE public.resident_link_requests_id_seq FROM {$role}");
                }
            }

            DB::statement('REVOKE ALL ON TABLE public.resident_link_requests FROM PUBLIC');
            DB::statement('REVOKE ALL ON SEQUENCE public.resident_link_requests_id_seq FROM PUBLIC');
        }
    }

    public function down(): void
    {
        if (DB::table('resident_link_requests')->exists() || DB::table('identity_verifications')->whereNotNull('approved_identity')->exists()) {
            throw new RuntimeException('Resident link or approved identity records exist and must be retained.');
        }

        Schema::dropIfExists('resident_link_requests');
        Schema::table('identity_verifications', fn (Blueprint $table) => $table->dropColumn('approved_identity'));
        Schema::table('citizen_profiles', fn (Blueprint $table) => $table->dropConstrainedForeignId('superseded_by_profile_id'));
    }
};
