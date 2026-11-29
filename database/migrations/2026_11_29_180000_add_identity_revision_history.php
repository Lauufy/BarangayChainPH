<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->string('status', 32)->default('pending')->change();
            $table->json('revision_history')->nullable();
        });
        Schema::create('permit_edit_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');
            $table->text('encrypted_changes');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permit_edit_history');
        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->dropColumn('revision_history');
        });
    }
};
