<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('request_type', 12)->default('new')->index();
            $table->foreignId('original_issued_document_id')->nullable()->index()
                ->constrained('issued_documents')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_issued_document_id');
            $table->dropColumn('request_type');
        });
    }
};
