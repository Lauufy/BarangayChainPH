<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // All monetary values are integer centavos. Percentages use basis points.
        Schema::create('service_fees', function (Blueprint $t) {
            $t->id();
            $t->string('service_type')->unique();
            $t->bigInteger('amount');
            $t->timestampsTz();
        });
        Schema::create('discounts', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->enum('kind', ['fixed', 'percent']);
            $t->bigInteger('value');
            $t->timestampsTz();
        });
        Schema::create('payment_settings', function (Blueprint $t) {
            $t->id();
            $t->string('account_name');
            $t->string('account_number');
            $t->text('instructions');
            $t->string('qr_path');
            $t->timestampsTz();
        });
        Schema::table('service_requests', function (Blueprint $t) {
            $t->bigInteger('original_fee')->default(0);
            $t->foreignId('discount_id')->nullable()->constrained();
            $t->bigInteger('discount_amount')->default(0);
            $t->bigInteger('total_due')->default(0);
            $t->string('payment_status')->default('free');
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('service_request_id')->constrained();
            $t->foreignId('submitted_by')->constrained('users');
            $t->foreignId('reviewed_by')->nullable()->constrained('users');
            $t->timestampTz('reviewed_at')->nullable();
            $t->enum('method', ['cash', 'qr']);
            $t->enum('status', ['for_verification', 'paid', 'rejected']);
            $t->bigInteger('amount');
            $t->string('reference')->nullable()->unique();
            $t->string('proof_path')->nullable();
            $t->text('reason')->nullable();
            $t->timestampsTz();
            $t->index(['service_request_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX payments_one_active ON payments(service_request_id) WHERE status IN ('paid','for_verification')");
        if (DB::getDriverName() === 'pgsql') {
            foreach (['service_fees', 'discounts', 'payment_settings', 'payments'] as $table) {
                DB::statement("ALTER TABLE $table ENABLE ROW LEVEL SECURITY");
            }
            DB::statement("ALTER TABLE service_requests ADD CONSTRAINT valid_request_fee CHECK (discount_amount >= 0 AND total_due >= 0 AND total_due = original_fee - discount_amount AND ((total_due = 0 AND payment_status = 'free') OR (total_due > 0 AND payment_status IN ('unpaid','for_verification','rejected','paid'))))");
        }
    }

    public function down(): void
    {
        Schema::drop('payments');
        Schema::table('service_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('discount_id');
            $t->dropColumn(['original_fee', 'discount_amount', 'total_due', 'payment_status']);
        });
        Schema::drop('discounts');
        Schema::drop('payment_settings');
        Schema::drop('service_fees');
    }
};
