<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The front of the ID is deleted after approval, so its path can be empty.
    public function up(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->string('document_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Not reversed: approved records now have an empty path.
    }
};