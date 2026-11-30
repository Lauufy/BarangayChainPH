<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('permit_edit_history');
    }

    public function down(): void
    {
        Schema::create('permit_edit_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');
            $table->text('encrypted_changes');
        });
    }
};
