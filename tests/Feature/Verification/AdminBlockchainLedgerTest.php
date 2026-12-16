<?php

namespace Tests\Feature\Verification;

use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminBlockchainLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_submissions_with_an_overdue_operation_timestamp_are_flagged(): void
    {
        $this->freezeSecond();
        config(['blockchain.stalled_minutes' => 10]);
        BlockchainRecord::factory()->create(['tx_hash' => '0xfresh', 'submitted_at' => now()->subMinutes(10)]);
        BlockchainRecord::factory()->create(['tx_hash' => '0xunknown', 'created_at' => now()->subDay()]);
        BlockchainRecord::factory()->create(['recorded_at' => now()->subDay(), 'revoke_tx_hash' => '0xold', 'revoke_submitted_at' => now()->subMinutes(11)]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.blockchain-ledger.sections.table', ['status' => 'submitted']))
            ->assertOk()->assertSee('Revocation overdue')->assertDontSee('Issuance overdue');
    }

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
            ->get(route('admin.blockchain-ledger.sections.table', ['search' => 'PERMIT-LEDGER-1', 'from' => today('Asia/Manila')->toDateString(), 'sort' => 'oldest']))
            ->assertOk()
            ->assertSee('PERMIT-LEDGER-1')
            ->assertSee('/tx/'.$txHash, false)
            ->assertSee('data-table-key="blockchain-ledger"', false)
            ->assertSee('placeholder="Search by transaction or permit number"', false);
    }

    public function test_stats_include_submitted_records_and_refresh_after_a_record_is_saved(): void
    {
        $path = storage_path('framework/testing/ledger-'.uniqid());
        config(['cache.default' => 'file', 'cache.stores.file.path' => $path]);
        $this->beforeApplicationDestroyed(fn () => \Illuminate\Support\Facades\File::deleteDirectory($path));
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

        $this->get(route('admin.blockchain-ledger.sections.stats'))
            ->assertOk()
            ->assertViewHas('submittedLatest', fn ($value) => is_string($value))
            ->assertSee(now()->format('M d, Y'));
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

    public function test_ledger_full_page_fallback_renders_stats_and_preserves_pagination(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['blockchain.view'],
        ]);
        BlockchainRecord::factory()->count(11)->create();

        $this->actingAs($staff)
            ->get(route('admin.blockchain-ledger.index', ['full' => 1, 'per_page' => 10]))
            ->assertOk()
            ->assertSee('Confirmed Transactions')
            ->assertSee('Issue Transaction')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.blockchain-ledger.index', ['full' => 1, 'per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_legacy_issued_documents_are_backfilled_as_pending_without_dispatching_jobs(): void
    {
        $legacyDocument = IssuedDocument::factory()->create();
        $documentWithRecord = IssuedDocument::factory()->create();
        BlockchainRecord::factory()
            ->for($documentWithRecord, 'issuedDocument')
            ->create(['tx_hash' => '0xexisting']);

        Queue::fake();
        $migration = require database_path('migrations/2026_11_29_225913_backfill_missing_blockchain_records.php');

        $migration->up();

        $record = BlockchainRecord::where('issued_document_id', $legacyDocument->id)->firstOrFail();

        $this->assertSame('pending', $record->issuanceState());
        $this->assertSame(config('blockchain.network'), $record->network);
        $this->assertSame(config('blockchain.contract'), $record->contract);
        $this->assertDatabaseCount('blockchain_records', 2);
        $this->assertDatabaseHas('blockchain_records', [
            'issued_document_id' => $documentWithRecord->id,
            'tx_hash' => '0xexisting',
        ]);
        Queue::assertNothingPushed();

        $migration->up();

        $this->assertDatabaseCount('blockchain_records', 2);
    }
}
