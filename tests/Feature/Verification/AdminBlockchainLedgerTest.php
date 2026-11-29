<?php

namespace Tests\Feature\Verification;

use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminBlockchainLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_ledger_lists_a_recorded_permit_with_its_explorer_link(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['blockchain.view'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);

        $application = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-'.Str::upper(Str::random(12)),
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::APPROVED,
            'permit_number' => 'PERMIT-LEDGER-1',
        ]);

        $document = IssuedDocument::create([
            'service_request_id' => $application->id,
            'document_uuid' => (string) Str::uuid(),
            'document_number' => $application->permit_number,
            'version' => 1,
            'disk' => 'local',
            'file_path' => 'issued-documents/test.pdf',
            'file_hash' => str_repeat('a', 64),
            'issued_at' => now(),
        ]);

        $txHash = '0x'.str_repeat('ab', 32);

        BlockchainRecord::create([
            'issued_document_id' => $document->id,
            'tx_hash' => $txHash,
            'recorded_at' => now(),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.blockchain-ledger.sections.table', ['search' => 'not-in-record']))
            ->assertOk()
            ->assertSee('PERMIT-LEDGER-1')
            ->assertSee('/tx/'.$txHash, false)
            ->assertSee('data-table-key="blockchain-ledger"', false)
            ->assertSee('placeholder="Search by transaction or permit number"', false);
    }

    public function test_stats_include_submitted_records_and_refresh_after_a_record_is_saved(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['blockchain.view'],
        ]);

        $this->actingAs($staff)
            ->get(route('admin.blockchain-ledger.sections.stats'))
            ->assertOk()
            ->assertViewHas('submitted', 0);

        BlockchainRecord::factory()->create();
        BlockchainRecord::factory()->create([
            'tx_hash' => '0xsubmitted',
            'submitted_at' => now(),
        ]);
        BlockchainRecord::factory()->create([
            'error' => 'Blockchain issue failed: ContractPaused',
        ]);
        BlockchainRecord::factory()->create([
            'error' => 'Blockchain issue failed: RPC unavailable',
        ]);

        $this->get(route('admin.blockchain-ledger.sections.stats'))
            ->assertOk()
            ->assertViewHas('submitted', 1)
            ->assertViewHas('waiting', 2)
            ->assertViewHas('failed', 1)
            ->assertSee('Submitted Transactions')
            ->assertSee('Awaiting on-chain confirmation');
    }

    public function test_ledger_total_and_submitted_filter_include_unconfirmed_records(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['blockchain.view'],
        ]);
        BlockchainRecord::factory()->create();
        $submitted = BlockchainRecord::factory()->create([
            'tx_hash' => '0xsubmitted',
            'submitted_at' => now(),
        ]);
        BlockchainRecord::factory()->create([
            'error' => 'Blockchain issue failed: ContractPaused',
        ]);
        BlockchainRecord::factory()->create([
            'error' => 'Blockchain issue failed: RPC unavailable',
        ]);

        $this->actingAs($staff)
            ->get(route('admin.blockchain-ledger.sections.table', ['status' => 'submitted']))
            ->assertOk()
            ->assertViewHas('total', 4)
            ->assertViewHas('records', fn ($records): bool => $records->total() === 1)
            ->assertSeeText($submitted->issuedDocument->document_number)
            ->assertSeeText('Submitted');
    }
}
