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
        Schema::table('users', function (Blueprint $table) {
            $table->index(['role', 'created_at'], 'users_role_created_at_report_idx');
        });

        Schema::table('service_requests', function (Blueprint $table) {
            $table->index(['service_type', 'created_at'], 'requests_type_created_report_idx');
            $table->index(['status', 'created_at'], 'requests_status_created_report_idx');
            $table->index(['created_at', 'status', 'processed_by'], 'requests_workload_report_idx');
            $table->index(['processed_at', 'status', 'processed_by'], 'requests_processor_report_idx');
        });

        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->index(['user_id', 'id'], 'identity_user_latest_report_idx');
            $table->index(['reviewed_at', 'status'], 'identity_reviewed_report_idx');
        });

        Schema::table('issued_documents', function (Blueprint $table) {
            $table->index(['issued_at', 'service_request_id'], 'issued_documents_period_report_idx');
            $table->index('revoked_at', 'issued_documents_revoked_report_idx');
        });

        Schema::table('verification_logs', function (Blueprint $table) {
            $table->index(['created_at', 'result'], 'verification_period_report_idx');
        });

        Schema::table('blockchain_records', function (Blueprint $table) {
            $table->index(['created_at', 'issued_document_id'], 'blockchain_period_report_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('blockchain_records', function (Blueprint $table) {
            $table->dropIndex('blockchain_period_report_idx');
        });

        Schema::table('verification_logs', function (Blueprint $table) {
            $table->dropIndex('verification_period_report_idx');
        });

        Schema::table('issued_documents', function (Blueprint $table) {
            $table->dropIndex('issued_documents_period_report_idx');
            $table->dropIndex('issued_documents_revoked_report_idx');
        });

        Schema::table('identity_verifications', function (Blueprint $table) {
            $table->dropIndex('identity_user_latest_report_idx');
            $table->dropIndex('identity_reviewed_report_idx');
        });

        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropIndex('requests_type_created_report_idx');
            $table->dropIndex('requests_status_created_report_idx');
            $table->dropIndex('requests_workload_report_idx');
            $table->dropIndex('requests_processor_report_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_created_at_report_idx');
        });
    }
};
