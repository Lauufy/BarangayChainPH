<?php

namespace App\Console\Commands;

use App\Models\ContractDeployment;
use App\Services\AuditLogger;
use App\Services\BlockchainRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class SyncContractDeployment extends Command
{
    protected $signature = 'blockchain:sync-deployment {transaction} {version} {owner}';

    protected $description = 'Validate the configured registry and activate its local deployment record';

    public function handle(BlockchainRegistry $registry, AuditLogger $audit): int
    {
        $network = ContractDeployment::network();
        $address = config('blockchain.contract');
        $transaction = $this->argument('transaction');
        $owner = $this->argument('owner');
        $version = $this->argument('version');
        $context = ['network' => $network, 'operator' => getenv('USERNAME') ?: (getenv('USER') ?: 'console'), 'contract' => preg_match('/^0x[0-9a-f]{40}$/iD', $address ?? '') ? $address : null,
            'transaction' => preg_match('/^0x[0-9a-f]{64}$/iD', $transaction) ? $transaction : null];

        return $audit->withinBackgroundExecution(function () use ($registry, $audit, $context, $address, $network, $transaction, $version, $owner) {
            $reason = 'Invalid contract address, creation hash, version or owner address.';
            try {
                Validator::make(compact('address', 'transaction', 'version', 'owner'), [
                    'address' => ['required', 'regex:/^0x[0-9a-f]{40}$/iD'],
                    'transaction' => ['required', 'regex:/^0x[0-9a-f]{64}$/iD'],
                    'owner' => ['required', 'regex:/^0x[0-9a-f]{40}$/iD'],
                    'version' => ['required', 'regex:/^[a-z0-9][a-z0-9._-]{0,19}$/iD'],
                ])->validate();
                $reason = 'Registry management lock unavailable. Check the cache and concurrent operations.';
                Cache::lock('registry-management:'.$network, 180)->block(2, function () use ($registry, $audit, $context, $address, $network, $transaction, $version, $owner, &$reason) {
                    $reason = 'Registry inspection unavailable. Check Node, its dependencies and RPC connectivity.';
                    $info = $registry->inspectDeployment($transaction, $owner);
                    $failure = match (true) {
                        empty($info['ok']) => $info['reason'] ?? 'rpc',
                        empty($info['chainMatches']) => 'network',
                        empty($info['compatible']) => 'interface',
                        (bool) strcasecmp($info['contract'] ?? '', $address) => 'address',
                        (bool) strcasecmp($info['owner'] ?? '', $owner) => 'owner',
                        default => null,
                    };
                    if ($failure !== null) {
                        $reason = match ($failure) {
                            'network' => 'RPC chain does not match the configured network.',
                            'address' => 'Check the contract address, checksum and deployed code.',
                            'missing_receipt' => 'Creation receipt unavailable. Verify BLOCKCHAIN_DEPLOY_TX on the configured chain.',
                            'receipt' => 'BLOCKCHAIN_DEPLOY_TX did not successfully create the configured contract.',
                            'confirmations' => 'Creation transaction needs more confirmations.',
                            'artifact' => 'Compiled PermitRegistry artifact missing or unreadable.',
                            'bytecode' => 'Compiled PermitRegistry bytecode differs from deployed code.',
                            'interface' => 'Could not verify registry, pause and owner methods.',
                            'key' => 'Issuer private key missing or invalid.',
                            'issuer' => 'Configured issuer is not authorized by the registry.',
                            'owner' => 'Check BLOCKCHAIN_DEPLOY_OWNER against the current owner and address checksum.',
                            default => 'Registry check failed. Verify RPC configuration and availability.',
                        };
                        throw new \RuntimeException('Registry validation failed.');
                    }
                    $reason = 'Could not persist deployment or audit records. Check database connectivity and migrations.';
                    DB::transaction(function () use ($audit, $context, $address, $network, $transaction, $version, $owner, $info, &$reason) {
                        if (ContractDeployment::active()?->pending_control) {
                            $reason = 'Reconcile the outstanding control before synchronization.';
                            throw new \RuntimeException($reason);
                        }
                        $networks = $network === 'sepolia' ? ['sepolia', 'live'] : [$network];
                        $row = ContractDeployment::whereIn('network', $networks)
                            ->whereRaw('lower(contract_address) = ?', [strtolower($address)])->first() ?? new ContractDeployment;
                        if ($row->deploy_tx_hash && strcasecmp($row->deploy_tx_hash, $transaction) !== 0) {
                            $reason = 'The recorded creation transaction conflicts with this receipt.';
                            throw new \RuntimeException($reason);
                        }
                        $activating = $row->active_network !== $network;
                        ContractDeployment::whereIn('network', $networks)
                            ->when($row->exists, fn ($query) => $query->whereKeyNot($row->getKey()))
                            ->update(['is_active' => false, 'active_network' => null]);
                        $row->fill(['network' => $network, 'contract_address' => $address, 'deploy_tx_hash' => $transaction,
                            'version' => $version, 'owner_address' => $owner, 'active_network' => $network, 'is_active' => true,
                            'deployed_at' => now()->setTimestamp($info['deployedAt']), 'synced_at' => now()])->save();
                        $details = $context + ['transaction' => $transaction, 'result' => 'validated'];
                        $audit->log('deployment_synchronized', $row, newValues: $details);
                        if ($activating) {
                            $audit->log('contract_activated', $row, newValues: $details);
                        }
                    });
                });
            } catch (Throwable) {
                $this->error('Synchronization failed. '.$reason);
                try {
                    $audit->log('deployment_sync_failed', null, newValues: $context + ['result' => 'failed', 'reason' => $reason]);
                } catch (Throwable) {
                    $this->error('Could not record the synchronization failure in the audit log.');
                }

                return self::FAILURE;
            }
            Cache::forget('blockchain.info');
            $this->info('Deployment validated and synchronized.');

            return self::SUCCESS;
        });
    }
}
