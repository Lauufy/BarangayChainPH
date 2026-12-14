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
        Schema::create('service_fees', function (Blueprint $table) {
            $table->id();
            $table->string('service_type')->unique();
            $table->decimal('amount', 12, 2);
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_fees ADD CHECK (amount >= 0)");
        }
        Rls::enable('service_fees');
    }

    public function down(): void
    {
        Schema::dropIfExists('service_fees');
    }
};
