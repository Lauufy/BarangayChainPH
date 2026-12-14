<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE public.identity_verifications DROP CONSTRAINT identity_verifications_method_fields');
        DB::statement(<<<'SQL'
            ALTER TABLE public.identity_verifications
            ADD CONSTRAINT identity_verifications_method_fields CHECK (
                (verification_method IS NULL AND user_id IS NOT NULL AND document_type IS NOT NULL)
                OR (verification_method IS NOT DISTINCT FROM 'in_person'
                    AND citizen_profile_id IS NOT NULL AND status = 'verified' AND reviewed_at IS NOT NULL
                    AND consented_at IS NOT NULL AND document_type IS NULL
                    AND document_path IS NULL AND document_back_key IS NULL)
            )
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (DB::table('identity_verifications')
            ->where('verification_method', 'in_person')
            ->whereNull('selfie_path')
            ->exists()) {
            throw new RuntimeException('Cannot roll back: in-person identity records without a selfie already exist.');
        }

        DB::statement('ALTER TABLE public.identity_verifications DROP CONSTRAINT identity_verifications_method_fields');
        DB::statement(<<<'SQL'
            ALTER TABLE public.identity_verifications
            ADD CONSTRAINT identity_verifications_method_fields CHECK (
                (verification_method IS NULL AND user_id IS NOT NULL AND document_type IS NOT NULL)
                OR (verification_method IS NOT DISTINCT FROM 'in_person'
                    AND citizen_profile_id IS NOT NULL AND status = 'verified' AND reviewed_at IS NOT NULL
                    AND consented_at IS NOT NULL AND selfie_path IS NOT NULL AND document_type IS NULL
                    AND document_path IS NULL AND document_back_key IS NULL)
            )
        SQL);
    }
};
