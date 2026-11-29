<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $network = config('blockchain.network');
        $contract = config('blockchain.contract');

        DB::table('blockchain_records')->insertUsing(
            ['issued_document_id', 'network', 'contract', 'created_at', 'updated_at'],
            DB::table('issued_documents as documents')
                ->select('documents.id')
                ->selectRaw('? as network', [$network])
                ->selectRaw('? as contract', [$contract])
                ->selectRaw('CURRENT_TIMESTAMP')
                ->selectRaw('CURRENT_TIMESTAMP')
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('blockchain_records')
                        ->whereColumn('blockchain_records.issued_document_id', 'documents.id');
                })
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep rows: they may have been reconciled or updated since this migration ran.
    }
};
