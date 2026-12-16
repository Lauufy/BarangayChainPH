<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->string('name', 80)->default('QR payment')->unique();
            $table->boolean('active')->default(true);
            $table->integer('revision')->default(1);
        });
        // The original singleton was inserted with an explicit id.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SELECT setval(pg_get_serial_sequence('payment_settings', 'id'), COALESCE(MAX(id),0)+1, false) FROM payment_settings");
        }
        // SQLite rebuilds the table to add a foreign key and loses partial-index predicates.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX payments_one_active');
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('payment_setting_id')->nullable()->constrained();
            $table->string('method_name', 80)->nullable();
            $table->string('receipt_number')->nullable()->unique();
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX payments_one_active ON payments(service_request_id) WHERE status IN ('paid','for_verification')");
        }
        DB::table('payments')->where('status', 'paid')->select('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                DB::table('payments')->where('id', $row->id)->update(['receipt_number' => 'RCP-'.str_pad($row->id, 8, '0', STR_PAD_LEFT)]);
            }
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX payments_one_active');
        }
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['receipt_number']);
            $table->dropConstrainedForeignId('payment_setting_id');
            $table->dropColumn(['method_name', 'receipt_number']);
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX payments_one_active ON payments(service_request_id) WHERE status IN ('paid','for_verification')");
        }
        Schema::table('payment_settings', function (Blueprint $table) {
            $table->dropUnique(['name']);
            $table->dropColumn(['name', 'active', 'revision']);
        });
    }
};
