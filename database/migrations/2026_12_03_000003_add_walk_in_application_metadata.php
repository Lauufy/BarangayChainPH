<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('submission_channel', 20)->default('online')->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('verification_method', 40)->nullable();
            $table->foreignId('identity_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('identity_checked_at')->nullable();
            $table->string('consent_method', 20)->nullable();
            $table->foreignId('consent_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('consent_confirmed_at')->nullable();
        });

        Schema::table('issued_documents', function (Blueprint $table): void {
            $table->string('release_method', 32)->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('released_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('service_requests')->where('submission_channel', 'walk_in')->exists()
            || DB::table('service_requests')->whereNull('user_id')->exists()
            || DB::table('issued_documents')->whereNotNull('release_method')->exists()) {
            throw new RuntimeException('Walk-in or release records exist; this migration cannot be rolled back without losing data.');
        }

        Schema::table('issued_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('released_by');
            $table->dropColumn(['release_method', 'released_at']);
        });

        Schema::table('service_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('identity_checked_by');
            $table->dropConstrainedForeignId('consent_confirmed_by');
            $table->dropIndex(['submission_channel']);
            $table->dropColumn([
                'submission_channel',
                'verification_method',
                'identity_checked_at',
                'consent_method',
                'consent_confirmed_at',
            ]);
            $table->foreignId('user_id')->nullable(false)->change();
        });
    }
};
