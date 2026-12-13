<?php

namespace Tests\Feature\Verification;

use App\Jobs\RecordPermitOnBlockchain;
use App\Jobs\RevokePermitOnBlockchain;
use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BlockchainRegistry;
use App\Services\PermitFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PermitBlockchainJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_beta_blocks_mainnet_writes_but_allows_historical_reads(): void
    {
        config(['app.permit_mode' => 'beta', 'blockchain.mainnet_writes_enabled' => true]);
        $registry = new BlockchainRegistry;
        // Inspect process settings without starting Node or signing anything.
        $settings = new \ReflectionMethod($registry, 'chainSettings');
        $read = $settings->invoke($registry, 'get-versioned', null, 'mainnet');
        $this->assertSame('1', $read['EXPECTED_CHAIN_ID']);
        $this->assertFalse($read['PRIVATE_KEY']);
        foreach (['prepare-versioned', 'prepare-revoke', 'submit-signed', 'submit-revocation', 'pause', 'unpause'] as $command) {
            try {
                $settings->invoke($registry, $command, null, 'mainnet');
                $this->fail('Unexpected Mainnet access for '.$command);
            } catch (RuntimeException $error) {
                $this->assertSame('Ethereum mainnet writes are disabled.', $error->getMessage());
            }
        }
    }

    public function test_a_beta_permit_cannot_be_anchored_to_mainnet_after_switching_modes(): void
    {
        config(['app.permit_mode' => 'beta']);
        $document = $this->makeDocument();
        $document->update(['document_number' => ServiceRequest::generatePermitNumber()]);
        config(['app.permit_mode' => 'official', 'blockchain.mainnet_writes_enabled' => true]);

        $this->expectExceptionMessage('Beta permits require Sepolia.');
        (new BlockchainRegistry)->issue($document->document_uuid, $document->file_hash, null, 'mainnet');
    }

    public function test_unanchored_versioned_permit_can_retry_on_the_upgraded_registry(): void
    {
        config(['blockchain.networks.sepolia.contract' => '0xupgraded']);
        $document = $this->makeDocument();
        $document->update(['canonical_fields' => ['number' => $document->document_number]]);
        BlockchainRecord::factory()->for($document)->create(['network' => 'sepolia', 'contract' => '0xlegacy']);

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('lookup')->once()->with($document->document_uuid, '0xlegacy', 'sepolia', true)
            ->andReturn(['ok' => false, 'code' => 'legacy_registry', 'exists' => false]);
        $registry->shouldReceive('lookup')->once()->with($document->document_uuid, '0xupgraded', 'sepolia', true)
            ->andReturn(['ok' => true, 'exists' => false]);
        $registry->shouldReceive('issueVersioned')->once()
            ->with($document->document_uuid, $document->file_hash, $document->version, PermitFields::commitment($document->canonical_fields), '0xupgraded', 'sepolia')
            ->andReturn(['ok' => true, 'txHash' => '0xissue']);

        (new RecordPermitOnBlockchain($document->id))->handle($registry);

        $record = $document->fresh()->blockchainRecord;
        $this->assertSame('0xupgraded', $record->contract);
        $this->assertSame('0xissue', $record->tx_hash);
        $this->assertNotNull($record->recorded_at);
    }

    public function test_record_job_saves_the_blockchain_transaction_after_success(): void
    {
        $document = $this->makeDocument();

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')
            ->once()
            ->with($document->document_uuid, $document->file_hash)
            ->andReturn(['ok' => true, 'status' => 'not_found']);
        $registry->shouldReceive('issue')
            ->once()
            ->with($document->document_uuid, $document->file_hash)
            ->andReturn(['ok' => true, 'txHash' => '0xissue', 'contract' => '0xcontract']);

        (new RecordPermitOnBlockchain($document->id))->handle($registry);

        $record = $document->fresh()->blockchainRecord;

        $this->assertSame('0xissue', $record->tx_hash);
        $this->assertSame('0xcontract', $record->contract);
        $this->assertSame(config('blockchain.network'), $record->network);
        $this->assertNotNull($record->recorded_at);
        $this->assertNull($record->error);
    }

    public function test_paused_contract_issue_is_logged_as_a_failure_immediately(): void
    {
        $document = $this->makeDocument();

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')
            ->once()
            ->with($document->document_uuid, $document->file_hash)
            ->andReturn(['ok' => true, 'status' => 'not_found']);
        $registry->shouldReceive('issue')
            ->once()
            ->with($document->document_uuid, $document->file_hash)
            ->andReturn(['ok' => false, 'error' => 'ContractPaused']);

        (new RecordPermitOnBlockchain($document->id))->handle($registry);

        $record = $document->fresh()->blockchainRecord;

        $this->assertModelExists($record);
        $this->assertSame('Blockchain issue failed: ContractPaused', $record->error);
        $this->assertSame(config('blockchain.contract'), $record->contract);
        $this->assertNull($record->recorded_at);
    }

    public function test_record_job_recovers_the_transaction_hash_when_the_permit_is_already_valid(): void
    {
        $document = $this->makeDocument();

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')
            ->once()
            ->andReturn(['ok' => true, 'status' => 'valid']);
        $registry->shouldReceive('findIssuanceTransaction')
            ->once()
            ->with($document->document_uuid, null)
            ->andReturn(['ok' => true, 'found' => true, 'txHash' => '0xrecovered', 'blockNumber' => 42]);

        (new RecordPermitOnBlockchain($document->id))->handle($registry);

        $record = $document->fresh()->blockchainRecord;

        $this->assertSame('0xrecovered', $record->tx_hash);
        $this->assertNotNull($record->recorded_at);
        $this->assertNull($record->error);
    }

    public function test_record_job_saves_a_retryable_warning_when_transaction_hash_recovery_fails(): void
    {
        $document = $this->makeDocument();

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')
            ->once()
            ->andReturn(['ok' => true, 'status' => 'valid']);
        $registry->shouldReceive('findIssuanceTransaction')
            ->once()
            ->andReturn(['ok' => true, 'found' => false]);

        (new RecordPermitOnBlockchain($document->id))->handle($registry);

        $record = $document->fresh()->blockchainRecord;

        $this->assertNull($record->tx_hash);
        $this->assertNotNull($record->recorded_at);
        $this->assertStringStartsWith(BlockchainRecord::TX_HASH_RECOVERY_ERROR, $record->error);
    }

    public function test_revoke_job_saves_the_blockchain_transaction_after_success(): void
    {
        $document = $this->makeDocument(['revoked_at' => now()]);
        BlockchainRecord::create([
            'issued_document_id' => $document->id,
            'contract' => '0xold',
            'recorded_at' => now(),
        ]);

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')
            ->once()
            ->with($document->document_uuid, $document->file_hash, '0xold', 'sepolia')
            ->andReturn(['ok' => true, 'status' => 'valid']);
        $registry->shouldReceive('revoke')
            ->once()
            ->with($document->document_uuid, '0xold', 'sepolia')
            ->andReturn(['ok' => true, 'txHash' => '0xrevoke']);

        (new RevokePermitOnBlockchain($document->id))->handle($registry);

        $record = $document->fresh()->blockchainRecord;

        $this->assertSame('0xrevoke', $record->revoke_tx_hash);
        $this->assertNotNull($record->revoked_at);
        $this->assertNull($record->error);
    }

    public function test_revoke_job_clears_errors_when_no_blockchain_record_exists(): void
    {
        $document = $this->makeDocument(['revoked_at' => now()]);
        BlockchainRecord::create([
            'issued_document_id' => $document->id,
            'error' => 'The original recording failed.',
        ]);

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')
            ->once()
            ->with($document->document_uuid, $document->file_hash, null, 'sepolia')
            ->andReturn(['ok' => true, 'status' => 'not_found']);
        $registry->shouldNotReceive('revoke');

        (new RevokePermitOnBlockchain($document->id))->handle($registry);

        $record = $document->fresh()->blockchainRecord;

        $this->assertNull($record->error);
        $this->assertNull($record->revoked_at);
    }

    public function test_record_job_does_not_issue_when_verification_fails(): void
    {
        $document = $this->makeDocument();

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')
            ->once()
            ->andReturn(['ok' => false, 'error' => 'RPC unavailable']);
        $registry->shouldNotReceive('issue');

        try {
            (new RecordPermitOnBlockchain($document->id))->handle($registry);
            $this->fail('A failed blockchain verification must not attempt issuance.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Blockchain verification failed: RPC unavailable', $exception->getMessage());
        }
    }

    public function test_recovery_does_not_broadcast_an_unsubmitted_permit(): void
    {
        $document = $this->makeDocument();
        $record = BlockchainRecord::factory()->for($document)->create();
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')->once()->andReturn(['ok' => true, 'status' => 'not_found']);
        $registry->shouldNotReceive('issue');

        (new RecordPermitOnBlockchain($document->id, reconcileOnly: true))->handle($registry);

        $this->assertSame('pending', $record->fresh()->issuanceState());
        $this->assertNull($record->fresh()->tx_hash);
    }

    public function test_recovery_confirms_an_issuance_receipt_without_the_original_signature(): void
    {
        $document = $this->makeDocument();
        $hash = '0x'.str_repeat('1', 64);
        $record = BlockchainRecord::factory()->for($document)->create(['tx_hash' => $hash]);
        $timestamp = 1797033600;
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')->once()->andReturn(['ok' => true, 'status' => 'valid']);
        $registry->shouldReceive('reconcilePermitReceipt')->once()
            ->andReturn(['ok' => true, 'status' => 'confirmed', 'timestamp' => $timestamp]);
        $registry->shouldNotReceive('issue');

        (new RecordPermitOnBlockchain($document->id, reconcileOnly: true))->handle($registry);

        $record->refresh();
        $this->assertSame($hash, $record->tx_hash);
        $this->assertSame($timestamp, $record->recorded_at->getTimestamp());
    }

    public function test_recovery_preserves_an_unconfirmed_transaction_and_signature(): void
    {
        $document = $this->makeDocument();
        $hash = '0x'.str_repeat('2', 64);
        $record = BlockchainRecord::factory()->for($document)->create(['tx_hash' => $hash, 'signed_transaction' => 'signed']);
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')->once()->andReturn(['ok' => true, 'status' => 'not_found']);
        $registry->shouldReceive('reconcilePermitReceipt')->once()->andReturn(['ok' => true, 'status' => 'pending']);
        $registry->shouldNotReceive('issue');

        (new RecordPermitOnBlockchain($document->id, reconcileOnly: true))->handle($registry);

        $record->refresh();
        $this->assertSame($hash, $record->tx_hash);
        $this->assertSame('signed', $record->signed_transaction);
        $this->assertNull($record->recorded_at);
    }

    public function test_retry_stops_on_an_unverified_saved_receipt(): void
    {
        $document = $this->makeDocument();
        $hash = '0x'.str_repeat('3', 64);
        $record = BlockchainRecord::factory()->for($document)->create(['tx_hash' => $hash]);
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')->once()->andReturn(['ok' => true, 'status' => 'not_found']);
        $registry->shouldReceive('reconcilePermitReceipt')->once()->andReturn(['ok' => false]);
        $registry->shouldNotReceive('issue');

        try {
            (new RecordPermitOnBlockchain($document->id))->handle($registry);
            $this->fail('An unverified receipt must stop the retry.');
        } catch (RuntimeException $exception) {
            $this->assertSame('The saved issuance receipt could not be verified.', $exception->getMessage());
            $this->assertSame($hash, $record->fresh()->tx_hash);
        }
    }

    public function test_recovery_uses_the_revocation_event_timestamp_and_does_not_send_again(): void
    {
        $document = $this->makeDocument(['revoked_at' => now()]);
        $hash = '0x'.str_repeat('4', 64);
        $record = BlockchainRecord::factory()->for($document)->create(['recorded_at' => now(), 'revoke_tx_hash' => $hash]);
        $timestamp = 1797033600;
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('verify')->once()->andReturn(['ok' => true, 'status' => 'revoked']);
        $registry->shouldReceive('reconcilePermitReceipt')->once()->withArgs(fn ($candidate, $uuid, $contract, $revoking) => $candidate->is($record) && $uuid === $document->document_uuid && $revoking)
            ->andReturn(['ok' => true, 'status' => 'confirmed', 'timestamp' => $timestamp]);
        $registry->shouldNotReceive('revoke');

        (new RevokePermitOnBlockchain($document->id, reconcileOnly: true))->handle($registry);

        $record->refresh();
        $this->assertSame($hash, $record->revoke_tx_hash);
        $this->assertSame($timestamp, $record->revoked_at->getTimestamp());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeDocument(array $attributes = []): IssuedDocument
    {
        $citizen = User::factory()->create([
            'role' => 'citizen',
        ]);
        $application = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-'.Str::upper(Str::random(12)),
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::APPROVED,
            'permit_number' => 'PERMIT-'.Str::upper(Str::random(12)),
        ]);

        return IssuedDocument::create(array_merge([
            'service_request_id' => $application->id,
            'document_uuid' => (string) Str::uuid(),
            'document_number' => $application->permit_number,
            'version' => 1,
            'disk' => 'local',
            'file_path' => 'issued-documents/test.pdf',
            'file_hash' => str_repeat('a', 64),
            'issued_at' => now(),
        ], $attributes));
    }
}
