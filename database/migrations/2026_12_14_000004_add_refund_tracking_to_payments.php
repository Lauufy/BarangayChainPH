<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('refund_reference')->nullable()->unique();
            $table->string('xendit_refund_id')->nullable()->unique();
            $table->enum('refund_status', ['pending', 'failed', 'succeeded'])->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['refund_reference']);
            $table->dropUnique(['xendit_refund_id']);
            $table->dropIndex(['refund_status']);
            $table->dropColumn(['refund_reference', 'xendit_refund_id', 'refund_status']);
        });
    }
};
