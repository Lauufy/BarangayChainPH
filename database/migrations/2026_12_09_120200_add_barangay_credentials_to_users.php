<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestampTz('barangay_credentials_issued_at')->nullable();
            $table->boolean('resident_password_setup_required')->default(false);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('barangay_credentials_issued_at')->exists()) {
            throw new RuntimeException('Barangay-issued accounts must retain their credential state.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'barangay_credentials_issued_at',
            'resident_password_setup_required',
        ]));
    }
};
