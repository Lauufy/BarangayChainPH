<?php

use App\Support\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key')->unique();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('event_type');
            $table->string('outcome', 32)->default('pending');
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
        });

        Rls::enable('payment_webhook_events');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
    }
};
