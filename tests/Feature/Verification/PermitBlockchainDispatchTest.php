<?php

namespace Tests\Feature\Verification;

use App\Jobs\RecordPermitOnBlockchain;
use App\Jobs\RevokePermitOnBlockchain;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BlockchainRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\StartsPermitReview;
use Tests\TestCase;

class PermitBlockchainDispatchTest extends TestCase
{
    use RefreshDatabase;
    use StartsPermitReview;

    public function test_approval_and_reissuance_queue_blockchain_record_and_revocation(): void
    {
        Queue::fake();
        Storage::fake('supabase');

        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.approve', 'permits.reissue'],
        ]);
        $citizen = User::factory()->create([
            'role' => 'citizen',
        ]);
        $application = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-20261110-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);

        $this->startReview($staff, $application);
        $this->post(route('admin.permits.approve', $application), [
            'expires_at' => now()->addMonths(6)->toDateString(),
        ])
            ->assertRedirect(route('admin.permits.show', $application));

        $firstDocument = $application->issuedDocuments()->firstOrFail();

        Queue::assertPushed(
            RecordPermitOnBlockchain::class,
            fn (RecordPermitOnBlockchain $job): bool => $job->issuedDocumentId === $firstDocument->id
        );
        $this->assertModelExists($firstDocument->blockchainRecord);
        $this->assertNull($firstDocument->fresh()->blockchainRecord->error);

        $this->actingAs($staff)
            ->post(route('admin.permits.reissue', $application), [
                'expires_at' => now()->addYear()->toDateString(),
            ])
            ->assertRedirect(route('admin.permits.show', $application));

        $secondDocument = $application->issuedDocuments()
            ->where('version', 2)
            ->firstOrFail();

        $this->assertNotNull($firstDocument->fresh()->revoked_at);
        $this->assertDatabaseHas('issued_documents', [
            'id' => $secondDocument->id,
            'revoked_at' => null,
        ]);

        Queue::assertPushed(
            RevokePermitOnBlockchain::class,
            fn (RevokePermitOnBlockchain $job): bool => $job->issuedDocumentId === $firstDocument->id
        );
        Queue::assertPushed(
            RecordPermitOnBlockchain::class,
            fn (RecordPermitOnBlockchain $job): bool => $job->issuedDocumentId === $secondDocument->id
        );
    }

    public function test_approval_still_works_when_the_blockchain_is_down(): void
    {
        Storage::fake('supabase');

        // The registry says the blockchain cannot be reached
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldNotReceive('contractInfo');
        $registry->shouldReceive('lookup')->once()->andReturn(['ok' => false, 'error' => 'RPC down']);

        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.approve'],
        ]);
        $citizen = User::factory()->create([
            'role' => 'citizen',
        ]);
        $application = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-20261110-0002',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);

        // This test does not fake the queue, so the job really runs (and fails)
        $this->startReview($staff, $application);
        $this->post(route('admin.permits.approve', $application), [
            'expires_at' => now()->addMonths(6)->toDateString(),
        ])
            ->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success');

        $this->assertSame(1, $application->issuedDocuments()->count());
        $record = $application->issuedDocuments()->sole()->blockchainRecord;
        $this->assertNull($record->recorded_at);
        $this->assertNull($record->tx_hash);
        $this->assertSame('Blockchain verification failed: RPC down', $record->error);
    }

    public function test_approval_skips_live_contract_lookup_and_worker_reports_paused_contract(): void
    {
        Queue::fake();
        Storage::fake('supabase');

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('contractInfo')->once()->andReturn([
            'ok' => true,
            'contract' => '0x'.str_repeat('a', 40),
            'chainId' => 1,
            'chainMatches' => true,
            'issuer' => '0x'.str_repeat('b', 40),
            'balance' => '1',
            'hasCode' => true,
            'owner' => '0x'.str_repeat('b', 40),
            'isOwner' => true,
            'issuerAuthorized' => true,
            'paused' => true,
            'supportsPause' => true,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-20261114-PAUSED',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);

        $this->startReview($admin, $application);
        $this->post(route('admin.permits.approve', $application), [
            'expires_at' => now()->addMonths(6)->toDateString(),
        ])
            ->assertRedirect(route('admin.permits.show', $application));

        $record = $application->issuedDocuments()->firstOrFail()->blockchainRecord;

        $this->assertModelExists($record);
        $registry->shouldNotHaveReceived('contractInfo');
        $this->assertNull($record->error);
        $this->assertNull($record->recorded_at);
        Queue::assertPushed(RecordPermitOnBlockchain::class, 1);

        $registry->shouldReceive('lookup')->once()->andReturn(['ok' => true, 'exists' => false]);
        $registry->shouldReceive('issueVersioned')->once()->andReturn(['ok' => false, 'error' => 'ContractPaused']);
        Queue::pushed(RecordPermitOnBlockchain::class)->sole()->handle($registry);
        $this->assertSame('Blockchain issue failed: ContractPaused', $record->refresh()->error);
        $this->assertNull($record->recorded_at);

        $this->actingAs($admin)
            ->get(route('admin.smart-contracts.sections.content'))
            ->assertOk()
            ->assertSee('Paused')
            ->assertViewHas('attention', fn (array $counts) => $counts['paused'] === 1);
    }

    public function test_approving_without_an_expiry_date_is_rejected(): void
    {
        Storage::fake('supabase');

        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.approve'],
        ]);
        $citizen = User::factory()->create([
            'role' => 'citizen',
        ]);
        $application = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-20261110-0002',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);

        $this->startReview($staff, $application);
        $this->post(route('admin.permits.approve', $application))
            ->assertSessionHasErrors('expires_at');

        $this->assertSame(0, $application->issuedDocuments()->count());
    }
}
