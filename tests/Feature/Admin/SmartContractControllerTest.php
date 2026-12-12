<?php

namespace Tests\Feature\Admin;

use App\Jobs\RecordPermitOnBlockchain;
use App\Models\BlockchainRecord;
use App\Models\ContractDeployment;
use App\Models\User;
use App\Services\BlockchainRegistry;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SmartContractControllerTest extends TestCase
{
    use RefreshDatabase;

    private function deployment(): array
    {
        $contract = '0x'.str_repeat('a', 40);
        $owner = '0x'.str_repeat('b', 40);
        config(['blockchain.network' => 'sepolia', 'blockchain.chain_id' => 11155111, 'blockchain.contract' => $contract]);
        ContractDeployment::create(['network' => 'sepolia', 'active_network' => 'sepolia', 'contract_address' => $contract,
            'owner_address' => $owner, 'is_active' => true, 'version' => '2.1', 'synced_at' => now()]);

        return compact('contract', 'owner') + ['hasCode' => true, 'compatible' => true, 'supportsPause' => true,
            'paused' => false, 'isOwner' => true, 'chainMatches' => true, 'chainId' => 11155111, 'issuerAuthorized' => true, 'issuer' => $owner];
    }

    public function test_staff_monitor_offline_without_management_access(): void
    {
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->once()->andReturn(null);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['contracts.view']]);
        $this->actingAs($staff)->get(route('admin.smart-contracts.index'))->assertOk()
            ->assertSee('Smart Contract Management')
            ->assertSee(route('admin.smart-contracts.sections.content'), false)
            ->assertDontSee('Blockchain status unavailable');
        $this->actingAs($staff)->get(route('admin.smart-contracts.sections.content'))->assertOk()
            ->assertSee('Blockchain status unavailable')->assertSee('No deployments recorded')->assertDontSee('Blockchain Transactions')
            ->assertDontSee('Authorized Officials')->assertDontSee('Retry failed transactions');
        $this->post(route('admin.smart-contracts.pause'), ['paused' => 1])->assertForbidden();
        $this->post(route('admin.smart-contracts.recovery', 'retry'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]))
            ->get(route('admin.smart-contracts.index'))->assertForbidden();
        $this->get(route('admin.smart-contracts.sections.content'))->assertForbidden();
    }

    public function test_initial_response_skips_registry_and_ledger_data_queries(): void
    {
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('contractInfo');
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['contracts.view']]);

        $this->actingAs($staff)->get(route('admin.smart-contracts.index'))->assertOk()
            ->assertSee('Smart Contract Management')
            ->assertSee(route('admin.smart-contracts.sections.content'), false);

        $this->assertSame([], array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'contract_deployments')
            || str_contains($sql, 'blockchain_records'))));
    }

    public function test_full_page_fallback_renders_registry_content_without_javascript(): void
    {
        $info = $this->deployment();
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->once()->andReturn($info);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['contracts.view']]);

        $this->actingAs($staff)->get(route('admin.smart-contracts.index', ['full' => 1]))
            ->assertOk()
            ->assertSee('Connected')
            ->assertSee('No deployments recorded.')
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_staff_never_render_pause_or_recovery_controls_even_when_they_are_contract_owner(): void
    {
        $info = $this->deployment();
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->once()->andReturn($info);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['contracts.view']]);

        $this->actingAs($staff)
            ->get(route('admin.smart-contracts.sections.content'))
            ->assertOk()
            ->assertSee('Your role has monitoring access.')
            ->assertDontSee('data-confirm-label="Pause blockchain recording"', false)
            ->assertDontSee('Retry failed transactions')
            ->assertDontSee('Recover pending transactions');
    }

    public function test_mismatched_or_unavailable_registry_prevents_writes_and_logs_failure(): void
    {
        $info = $this->deployment();
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('contractInfo')->times(3)->andReturn(null, ['chainMatches' => false] + $info, ['contract' => 'other'] + $info);
        $registry->shouldNotReceive('setPaused');
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (range(1, 3) as $attempt) {
            $this->actingAs($admin)->post(route('admin.smart-contracts.pause'), ['paused' => 1])->assertSessionHas('error');
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'contract_operation_failed', 'user_id' => $admin->id]);
    }

    public function test_pause_and_resume_require_receipt_and_requeue_only_paused_documents(): void
    {
        Queue::fake();
        $info = $this->deployment();
        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('contractInfo')->times(3)->andReturn($info, $info, ['paused' => true] + $info);
        $receipt = ['ok' => true, 'txHash' => '0x'.str_repeat('c', 64)] + $info;
        $registry->shouldReceive('setPaused')->with(true)->twice()->andReturn(['ok' => true], ['paused' => true] + $receipt);
        $registry->shouldReceive('setPaused')->with(false)->once()->andReturn($receipt);
        $record = BlockchainRecord::factory()->create(['network' => 'sepolia', 'contract' => $info['contract'], 'error' => 'ContractPaused']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('admin.smart-contracts.pause'), ['paused' => 1])->assertSessionHas('error');
        $this->post(route('admin.smart-contracts.pause'), ['paused' => 1])->assertSessionHas('success');
        $this->post(route('admin.smart-contracts.pause'), ['paused' => 0])->assertSessionHas('success');
        Queue::assertPushed(RecordPermitOnBlockchain::class, fn ($job) => $job->issuedDocumentId === $record->issued_document_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contract_resumed']);
    }

    public function test_registry_operation_restores_the_previous_execution_time_limit(): void
    {
        $info = $this->deployment();
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->once()->andReturn($info);
        $admin = User::factory()->create(['role' => 'admin']);
        $previousLimit = (int) ini_get('max_execution_time');

        $this->actingAs($admin)
            ->post(route('admin.smart-contracts.recovery', 'recover'))
            ->assertSessionHas('registry_notice');

        $this->assertSame($previousLimit, (int) ini_get('max_execution_time'));
    }

    public function test_recovery_uses_actual_states_and_links_to_the_ledger(): void
    {
        Queue::fake();
        $info = $this->deployment();
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->andReturn($info);
        $target = ['network' => 'sepolia', 'contract' => $info['contract']];
        $failed = BlockchainRecord::factory()->create($target + ['error' => 'RPC unavailable']);
        $pending = BlockchainRecord::factory()->create($target);
        BlockchainRecord::factory()->create($target + ['recorded_at' => now(), 'tx_hash' => '0x'.str_repeat('1', 64)]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.smart-contracts.sections.content'))->assertOk()
            ->assertSee(route('admin.blockchain-ledger.index', ['status' => 'failed']))->assertDontSee($failed->issuedDocument->document_number)->assertDontSee($pending->issuedDocument->document_number)
            ->assertSee('data-confirm-label="Pause blockchain recording"', false);
        $this->post(route('admin.smart-contracts.recovery', 'retry'))->assertSessionHas('registry_notice');
        $this->post(route('admin.smart-contracts.recovery', 'recover'))->assertSessionHas('registry_notice');
        Queue::assertPushed(RecordPermitOnBlockchain::class, 3);
        Queue::assertPushed(RecordPermitOnBlockchain::class, fn ($job) => $job->issuedDocumentId === $failed->issued_document_id && ! $job->reconcileOnly);
        Queue::assertPushed(RecordPermitOnBlockchain::class, fn ($job) => $job->issuedDocumentId === $pending->issued_document_id && ! $job->reconcileOnly);
        Queue::assertPushed(RecordPermitOnBlockchain::class, fn ($job) => $job->issuedDocumentId === $pending->issued_document_id && $job->reconcileOnly);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contract_recover']);
    }

    public function test_recovery_can_check_missing_hashes_while_issuance_is_paused(): void
    {
        Queue::fake();
        $info = $this->deployment();
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')
            ->andReturn(['paused' => true, 'issuerAuthorized' => false, 'isOwner' => false, 'issuer' => null] + $info);
        $record = BlockchainRecord::factory()->create([
            'network' => 'sepolia', 'contract' => $info['contract'], 'recorded_at' => now(),
        ]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.smart-contracts.recovery', 'recover'))
            ->assertSessionHas('registry_notice', 'Requested confirmation checks for 1 permit. Refresh the Blockchain Ledger to see the results.');

        Queue::assertPushed(RecordPermitOnBlockchain::class, fn ($job) => $job->issuedDocumentId === $record->issued_document_id && $job->reconcileOnly);
    }

    public function test_empty_recovery_notice_is_visible_on_the_lazy_page_after_redirect(): void
    {
        Queue::fake();
        $info = $this->deployment();
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->once()->andReturn($info);
        $index = route('admin.smart-contracts.index');

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from($index)
            ->followingRedirects()
            ->post(route('admin.smart-contracts.recovery', 'recover'))
            ->assertOk()
            ->assertSee('No eligible transactions on the active registry.');

        Queue::assertNothingPushed();
    }
}
