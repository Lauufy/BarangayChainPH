<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $table) {
            $table->string('service_type')->nullable();
            // Keep the existing fixed/percent constraint. A fixed amount can be a final price.
            $table->boolean('final_price')->default(false);
        });
        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('discount_name')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('discounts')->whereNotNull('service_type')->orWhere('final_price', true)->exists()) {
            throw new RuntimeException('Scoped discounts must be reviewed before reverting their pricing rules.');
        }
        Schema::table('service_requests', fn (Blueprint $table) => $table->dropColumn('discount_name'));
        Schema::table('discounts', fn (Blueprint $table) => $table->dropColumn(['service_type', 'final_price']));
    }
};
