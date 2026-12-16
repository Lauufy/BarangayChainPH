<?php

namespace App\Services;

use App\Jobs\RecordPermitOnBlockchain;
use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\ServiceRequestApproved;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Notification;
use Throwable;

class PermitApprovalService
{
    public function __construct(
        private DocumentIssuer $documentIssuer
    ) {}

    public function issue(ServiceRequest $serviceRequest, CarbonInterface $expiresAt, User $actor, ?int $discountId = null, ?int $expectedFee = null): IssuedDocument
    {
        $document = $this->documentIssuer->issue($serviceRequest, $expiresAt, $actor->id,$discountId,$expectedFee);

        if ($document->wasRecentlyCreated) {
            $this->recordOnBlockchain($document);

            $approved = $serviceRequest->fresh(['user', 'ticket']);

            $this->notify($approved, new ServiceRequestApproved($approved));

            $approved->ticket?->postSystemMessage(
                $approved->paymentCleared()
                    ? 'Your request was approved. Your PDF will be available on the Documents page after blockchain confirmation.'
                    : 'Your request was approved. Open My Applications to pay. Your PDF will be available after payment and blockchain confirmation.',
                close: true
            );
        }

        return $document;
    }

    public function recordOnBlockchain(IssuedDocument $document): bool
    {
        try {
            BlockchainRecord::firstOrCreate(
                ['issued_document_id' => $document->id],
                [
                    'network' => config('blockchain.network'),
                    'contract' => config('blockchain.contract'),
                ]
            );
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        try {
            RecordPermitOnBlockchain::dispatch($document->id)->afterCommit();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return true;
    }

    private function notify(ServiceRequest $serviceRequest, Notification $notification): void
    {
        try {
            $serviceRequest->user?->notify($notification);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
