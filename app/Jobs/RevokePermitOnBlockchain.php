<?php

namespace App\Jobs;

use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Services\BlockchainRegistry;
use App\Support\PermitStatusCache;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/** Revokes a permit's blockchain record after its local document is revoked. */
class RevokePermitOnBlockchain implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public array $backoff = [30, 120];

    public bool $reconcileOnly = false;

    public function __construct(public int $issuedDocumentId, bool $reconcileOnly = false)
    {
        $this->reconcileOnly = $reconcileOnly;
    }

    public int $uniqueFor = 900;

    public function uniqueId(): string
    {
        return $this->issuedDocumentId.($this->reconcileOnly ? ':recover' : '');
    }

    public function handle(BlockchainRegistry $registry): void
    {
        Cache::lock('permit-issuance:'.$this->issuedDocumentId, 300)->block(2, fn () => $this->revoke($registry));
    }

    private function revoke(BlockchainRegistry $registry): void
    {
        $document = IssuedDocument::with('blockchainRecord')->find($this->issuedDocumentId);

        if (! $document || ! $document->revoked_at || $document->blockchainRecord?->revoked_at) {
            return;
        }

        $record = $document->blockchainRecord;
        $contract = $record?->contract;

        $network = $document->blockchainRecord?->anchorNetwork();
        $target = $network ? [$network] : [];
        $existing = $registry->verify($document->document_uuid, $document->file_hash, $contract, ...$target);

        if (! ($existing['ok'] ?? false)) {
            throw new RuntimeException('Blockchain verification failed: '.($existing['error'] ?? 'unknown'));
        }

        $receipt = $record && filled($record->revoke_tx_hash)
            ? $registry->reconcilePermitReceipt($record, $document->document_uuid, $contract, revoking: true)
            : null;
        if ($receipt !== null && ! ($receipt['ok'] ?? false)) {
            throw new RuntimeException('The saved revocation receipt could not be verified.');
        }

        if (($existing['status'] ?? null) === 'not_found') {
            if (! $this->reconcileOnly && $receipt === null) {
                $record?->update(['error' => null]);
            }

            return;
        }

        if (($existing['status'] ?? null) === 'revoked') {
            $transaction = ($receipt['status'] ?? null) === 'confirmed'
                ? ['ok' => true, 'found' => true, 'txHash' => $record->revoke_tx_hash, 'timestamp' => $receipt['timestamp']]
                : $registry->findRevocationTransaction($document->document_uuid, $contract, $network);
            if (empty($transaction['ok']) || empty($transaction['found']) || empty($transaction['timestamp']) || empty($transaction['txHash'])) {
                return;
            }

            $this->save($document, [
                'revoke_tx_hash' => $transaction['txHash'],
                'revoked_at' => Carbon::createFromTimestamp($transaction['timestamp'], config('app.timezone')),
                'signed_revocation' => null,
            ]);
            PermitStatusCache::forget($document->document_uuid);

            return;
        }

        if (! in_array($existing['status'] ?? null, ['valid', 'mismatch'], true)) {
            throw new RuntimeException('Blockchain returned an unrecognized permit status.');
        }

        if ($this->reconcileOnly || ($receipt['status'] ?? null) === 'confirmed') {
            return;
        }

        $result = $registry->revoke($document->document_uuid, $contract, ...$target);

        if (! ($result['ok'] ?? false)) {
            throw new RuntimeException('Blockchain revoke failed: '.($result['error'] ?? 'unknown'));
        }

        if (! is_string($result['txHash'] ?? null) || $result['txHash'] === '') {
            throw new RuntimeException('Blockchain revoke returned no transaction hash.');
        }

        $this->save($document, [
            'revoke_tx_hash' => $result['txHash'],
            'signed_revocation' => null,
            'revoked_at' => now(),
        ]);
        PermitStatusCache::forget($document->document_uuid);
    }

    // Save into the permit's blockchain record (creates it if missing)
    private function save(IssuedDocument $document, array $values): void
    {
        BlockchainRecord::updateOrCreate(
            ['issued_document_id' => $document->id],
            $values + ['error' => null]
        );
    }

    public function failed(Throwable $e): void
    {
        // The permit row could be gone, so check first
        if (IssuedDocument::whereKey($this->issuedDocumentId)->exists()) {
            BlockchainRecord::updateOrCreate(
                ['issued_document_id' => $this->issuedDocumentId],
                ['error' => 'Blockchain revoke failed: '.($e instanceof RuntimeException && ! str_contains($e->getMessage(), '://') ? mb_substr($e->getMessage(), 0, 400) : 'RPC unavailable.')]
            );
        }
    }
}
