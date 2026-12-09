<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('document_type')->nullable()->change();
            $table->string('verification_method', 20)->nullable();
            $table->index(['citizen_profile_id', 'id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE public.identity_verifications ADD CONSTRAINT identity_verifications_method_fields CHECK (
                (verification_method IS NULL AND user_id IS NOT NULL AND document_type IS NOT NULL)
                OR (verification_method IS NOT DISTINCT FROM 'in_person'
                    AND citizen_profile_id IS NOT NULL AND status = 'verified' AND reviewed_at IS NOT NULL
                    AND consented_at IS NOT NULL AND selfie_path IS NOT NULL AND document_type IS NULL
                    AND document_path IS NULL AND document_back_key IS NULL)
            )
            SQL);

        $apiRoles = DB::table('pg_roles')->whereIn('rolname', ['anon', 'authenticated'])->pluck('rolname')->implode(', ');
        if ($apiRoles !== '') {
            DB::statement("CREATE POLICY identity_in_person_no_api_insert ON public.identity_verifications AS RESTRICTIVE FOR INSERT TO {$apiRoles} WITH CHECK (verification_method IS DISTINCT FROM 'in_person')");
            DB::statement("CREATE POLICY identity_in_person_no_api_update ON public.identity_verifications AS RESTRICTIVE FOR UPDATE TO {$apiRoles} USING (verification_method IS DISTINCT FROM 'in_person') WITH CHECK (verification_method IS DISTINCT FROM 'in_person')");
            DB::statement("CREATE POLICY identity_in_person_no_api_delete ON public.identity_verifications AS RESTRICTIVE FOR DELETE TO {$apiRoles} USING (verification_method IS DISTINCT FROM 'in_person')");
        }
    }

    public function down(): void
    {
        if (DB::table('identity_verifications')->whereNotNull('verification_method')->exists()) {
            throw new RuntimeException('In-person verification records must be retained.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP POLICY IF EXISTS identity_in_person_no_api_insert ON public.identity_verifications');
            DB::statement('DROP POLICY IF EXISTS identity_in_person_no_api_update ON public.identity_verifications');
            DB::statement('DROP POLICY IF EXISTS identity_in_person_no_api_delete ON public.identity_verifications');
            DB::statement('ALTER TABLE public.identity_verifications DROP CONSTRAINT identity_verifications_method_fields');
        }

        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->dropIndex(['citizen_profile_id', 'id']);
            $table->dropColumn('verification_method');
            $table->foreignId('user_id')->nullable(false)->change();
            $table->string('document_type')->nullable(false)->change();
        });
    }
};
