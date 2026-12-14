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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_request_id')->constrained()->restrictOnDelete();
            $table->string('reference_number')->unique();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('PHP');
            $table->decimal('amount_received', 12, 2)->nullable();
            $table->decimal('change', 12, 2)->nullable();
            $table->string('method', 32)->nullable();
            $table->enum('status', ['unpaid', 'pending', 'paid', 'failed', 'expired', 'waived', 'refunded'])->index();
            $table->string('xendit_session_id')->nullable()->unique();
            $table->string('xendit_payment_id')->nullable()->unique();
            foreach (['paid_at', 'waived_at', 'expires_at', 'refunded_at'] as $column) {
                $table->timestampTz($column)->nullable();
            }
            foreach (['received_by', 'waived_by', 'refunded_by'] as $column) {
                $table->foreignId($column)->nullable()->constrained('users')->restrictOnDelete();
            }
            $table->text('waiver_reason')->nullable();
            $table->text('refund_reason')->nullable();
            $table->index(['service_request_id', 'created_at']);
            $table->timestampsTz();
        });

        DB::statement("CREATE UNIQUE INDEX payments_one_active_per_request ON payments (service_request_id) WHERE status IN ('unpaid', 'pending', 'paid', 'waived')");
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payments ADD CHECK (amount >= 0 AND currency = 'PHP' AND (status <> 'paid' OR paid_at IS NOT NULL) AND (status <> 'waived' OR (waived_at IS NOT NULL AND NULLIF(TRIM(waiver_reason), '') IS NOT NULL AND (amount = 0 OR waived_by IS NOT NULL))))");
            DB::statement('ALTER TABLE payments ADD CHECK (method IS DISTINCT FROM \'cash\' OR (received_by IS NOT NULL AND amount_received IS NOT NULL AND amount_received >= amount AND "change" IS NOT NULL AND "change" = amount_received - amount))');
        }
        Rls::enable('payments');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
