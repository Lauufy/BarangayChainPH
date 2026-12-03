<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $unmappedRequests = DB::table('service_requests as requests')
            ->leftJoin('citizen_profiles as profiles', 'profiles.user_id', '=', 'requests.user_id')
            ->whereNull('profiles.id')
            ->count();
        $unmappedVerifications = DB::table('identity_verifications as verifications')
            ->leftJoin('citizen_profiles as profiles', 'profiles.user_id', '=', 'verifications.user_id')
            ->whereNull('profiles.id')
            ->count();

        if ($unmappedRequests > 0 || $unmappedVerifications > 0) {
            throw new RuntimeException("Resident backfill stopped: {$unmappedRequests} service request(s) and {$unmappedVerifications} identity verification(s) have no exact citizen profile match.");
        }

        Schema::table('citizen_profiles', function (Blueprint $table): void {
            $table->string('resident_number', 40)->nullable();
            $table->string('full_name')->nullable();
            $table->text('contact_phone')->nullable();
            $table->text('contact_email')->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('service_requests', function (Blueprint $table): void {
            $table->foreignId('citizen_profile_id')->nullable()->constrained('citizen_profiles')->nullOnDelete();
        });

        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->foreignId('citizen_profile_id')->nullable()->constrained('citizen_profiles')->nullOnDelete();
        });

        // Existing profile identity and timestamps are preserved; only a display name is copied from its linked account.
        DB::table('citizen_profiles')
            ->orderBy('id')
            ->chunkById(200, function ($profiles): void {
                foreach ($profiles as $profile) {
                    $name = DB::table('users')->where('id', $profile->user_id)->value('name');
                    DB::table('citizen_profiles')->where('id', $profile->id)->update([
                        'resident_number' => 'RES-'.Str::upper((string) Str::ulid()),
                        'full_name' => $name,
                    ]);

                    if ($profile->user_id !== null) {
                        DB::table('service_requests')->where('user_id', $profile->user_id)->update([
                            'citizen_profile_id' => $profile->id,
                        ]);
                        DB::table('identity_verifications')->where('user_id', $profile->user_id)->update([
                            'citizen_profile_id' => $profile->id,
                        ]);
                    }
                }
            });

        Schema::table('citizen_profiles', function (Blueprint $table): void {
            if (DB::getDriverName() === 'pgsql') {
                $table->dropForeign('citizen_profiles_user_id_foreign');
            }
            $table->foreignId('user_id')->nullable()->change();
            if (DB::getDriverName() === 'pgsql') {
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            }
            $table->string('resident_number', 40)->nullable(false)->change();
            $table->unique('resident_number');
        });

    }

    public function down(): void
    {
        throw new RuntimeException('Resident registry data is retained; this migration has no destructive rollback.');
    }
};
