<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->index(['ticket_id', 'created_at', 'id'], 'ticket_messages_ticket_created_id_idx');
        });

        Schema::table('permit_revisions', function (Blueprint $table) {
            $table->index(['service_request_id', 'id'], 'permit_revisions_request_id_id_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropIndex('ticket_messages_ticket_created_id_idx');
        });

        Schema::table('permit_revisions', function (Blueprint $table) {
            $table->dropIndex('permit_revisions_request_id_id_idx');
        });
    }
};
