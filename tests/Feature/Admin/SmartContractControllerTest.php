<?php

namespace Tests\Feature\Admin;

use App\Jobs\RecordPermitOnBlockchain;
use App\Models\BlockchainRecord;
use App\Models\ContractDeployment;
use App\Models\User;
use App\Services\BlockchainHealthService;
use App\Services\BlockchainRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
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

    public function test_worker_and_scheduler_signals_are_independent_and_expire(): void
    {
        $this->freezeSecond();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => 'default', 'blockchain.heartbeat_minutes' => 5]);
        $health = app(BlockchainHealthService::class);
        event(new Looping('database', 'other'));
        $this->assertSame('Unknown', $health->processes()['worker']['status']);
        event(new Looping('database', 'other,default'));
        $this->assertSame('Recent', $health->processes()['worker']['status']);
        $this->assertSame('Unknown', $health->processes()['scheduler']['status']);
        $this->travel(5)->minutes();
        $event = collect(app(Schedule::class)->events())->firstWhere('description', 'blockchain-scheduler-heartbeat');
        $event->run(app());
        $this->assertSame('Recent', $health->processes()['scheduler']['status']);
        $this->assertSame('Overdue', $health->processes()['worker']['status']);
        event(new Looping('database', 'default'));
        $this->assertSame('Recent', $health->processes()['worker']['status']);
    }

    public function test_verified_registry_alerts_persist_across_unavailable_checks_and_reopen(): void
    {
        $this->freezeSecond();
        config(['blockchain.low_balance_eth' => '0.01']);
        $healthy = $this->deployment() + ['balance' => '0.01'];
        $problem = ['paused' => true, 'balance' => '0.001'] + $healthy;
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->times(7)
            ->andReturn($problem, $problem, null, ['chainMatches' => false] + $healthy, $healthy, $problem, $problem);
        $admin = User::factory()->create(['role' => 'admin']);
        foreach ([2, 2, 2, 2, 4, 6, 6] as $count) {
            $this->actingAs($admin)->get(route('admin.smart-contracts.sections.content'))->assertOk();
            $this->assertSame($count, $admin->notifications()->count());
        }
        $data = $admin->notifications()->get()->pluck('data');
        $this->assertEqualsCanonicalizing(['paused', 'balance'], $data->where('open', false)->pluck('condition')->all());
        $this->assertStringNotContainsString($healthy['issuer'], $data->toJson());
        $notice = $admin->notifications()->firstOrFail();
        $this->post(route('admin.notifications.read', $notice->id), ['open' => 1])
            ->assertRedirect(route('admin.smart-contracts.index'));
        $this->assertNotNull($notice->fresh()->read_at);
        $this->assertSame(5, $admin->unreadNotifications()->count());
    }

    public function test_processing_alerts_follow_active_registry_records(): void
    {
        $info = $this->deployment();
        $admin = User::factory()->create(['role' => 'admin']);
        $target = ['network' => 'sepolia', 'contract' => $info['contract']];
        $failed = BlockchainRecord::factory()->create($target + ['error' => 'private failure detail']);
        $late = BlockchainRecord::factory()->create($target + ['tx_hash' => '0xissue', 'submitted_at' => now()->subHour()]);
        BlockchainRecord::factory()->create(['network' => 'mainnet', 'error' => 'failed']);
        $health = app(BlockchainHealthService::class);
        $health->checkProcessing();
        $health->checkProcessing();
        $data = $admin->notifications()->get()->pluck('data');
        $this->assertEqualsCanonicalizing(['failed', 'stalled'], $data->pluck('condition')->all());
        $this->assertStringNotContainsString('private failure detail', $data->toJson());
        $failed->forceFill(['error' => null, 'recorded_at' => now()])->save();
        $late->forceFill(['recorded_at' => now()])->save();
        $health->checkProcessing();
        $this->assertCount(2, $admin->notifications()->get()->pluck('data')->where('open', false));
    }

    public function test_health_distinguishes_active_registry_and_revocation_times(): void
    {
        $this->freezeSecond();
        config(['blockchain.low_balance_eth' => '0.01', 'blockchain.stalled_minutes' => 10]);
        $info = $this->deployment() + ['balance' => '0.009999999999999999'];
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->once()->andReturn($info);
        $target = ['network' => 'sepolia', 'contract' => $info['contract']];
        BlockchainRecord::factory()->create($target + ['tx_hash' => '0xissue', 'submitted_at' => now()->subMinutes(11)]);
        BlockchainRecord::factory()->create($target + ['tx_hash' => '0xunknown']);
        BlockchainRecord::factory()->create($target + ['recorded_at' => now()->subDay(), 'revoke_tx_hash' => '0xrevoke',
            'submitted_at' => now()->subDays(2), 'revoke_submitted_at' => now()->subMinutes(10)]);
        BlockchainRecord::factory()->create(['network' => 'live', 'contract' => null, 'error' => 'failed']);
        BlockchainRecord::factory()->create(['network' => 'mainnet', 'contract' => $info['contract'], 'error' => 'failed']);
        BlockchainRecord::factory()->create(['network' => 'sepolia', 'contract' => '0xold', 'recorded_at' => now()]);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['contracts.view']]);
        $this->actingAs($staff)->get(route('admin.smart-contracts.sections.content'))
            ->assertOk()->assertSee('Low issuer balance')->assertSee('No heartbeat available')
            ->assertDontSee(route('admin.blockchain-ledger.index'))
            ->assertViewHas('attention', fn ($counts) => $counts['submitted'] === 3 && $counts['failed'] === 1)
            ->assertViewHas('health', fn ($health) => $health['stalled'] === 1 && $health['last']->equalTo(now()->subDay()));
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
        $this->post(route('admin.smart-contracts.pause'), ['paused' => 1])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->post(route('admin.smart-contracts.recovery', 'retry'))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]))
            ->get(route('admin.smart-contracts.index'))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->get(route('admin.smart-contracts.sections.content'))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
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
