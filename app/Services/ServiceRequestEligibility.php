<?php

namespace App\Services;

use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Collection;

class ServiceRequestEligibility
{
    private const STATUS_LABELS = [
        ServiceRequest::PENDING => 'Pending',
        ServiceRequest::PROCESSING => 'Under review',
        ServiceRequest::RESUBMISSION_REQUIRED => 'Resubmission required',
        ServiceRequest::APPROVED => 'Approved',
    ];

    public function reissueStatus(User $citizen, IssuedDocument $document): ?string
    {
        $application = $document->serviceRequest;
        $service = $application->serviceConfig();
        $anchor = $document->blockchainRecord;

        if (! $application->paymentCleared() || ! $citizen->isIdentityVerified() || ! ($service['allow_reissue'] ?? false)
            || $application->status !== ServiceRequest::APPROVED
            || ! $document->isValid() || $document->replaced_by !== null
            || $application->issuedDocuments()->where('version', '>', $document->version)->exists()
            || $anchor?->recorded_at === null || $anchor->revoked_at !== null) {
            return 'This document is unavailable for reissue.';
        }

        if ($progress = self::activeReissue($document)) {
            $status = $progress->status === ServiceRequest::APPROVED
                ? 'Awaiting blockchain confirmation'
                : self::STATUS_LABELS[$progress->status];

            return "Reissue in progress. Status: {$status}.";
        }

        if ($document->expires_at === null || $document->isExpired()) {
            return 'Reissue requires a document with a current expiry date.';
        }

        $days = max(0, (int) ($service['reissue_window_days'] ?? config('barangay_services.reissue_window_days', 30)));
        $opens = $document->expires_at->copy()->timezone('Asia/Manila')->startOfDay()->subDays($days);

        return now('Asia/Manila')->lt($opens)
            ? 'Reissue available starting '.$opens->format('F j, Y').'.'
            : null;
    }

    public static function activeReissue(IssuedDocument $document): ?ServiceRequest
    {
        return ServiceRequest::query()
            ->where('original_issued_document_id', $document->id)
            ->where('request_type', ServiceRequest::TYPE_REISSUE)
            ->whereIn('status', array_keys(self::STATUS_LABELS))
            ->latest('id')->first();
    }

    public function reissuePurposes(ServiceRequest $application): array
    {
        $field = collect($application->serviceConfig()['fields'] ?? [])->firstWhere('key', 'purpose');

        return [...($field['options'] ?? ['Employment', 'Government transaction', 'Personal records']), 'Other'];
    }

    /** @return Collection<string, array{request: ServiceRequest, message: string}> */
    public function blockers(User $citizen, ?string $serviceType = null): Collection
    {
        $requests = ServiceRequest::query()
            ->visibleToCitizen($citizen)
            ->whereIn('status', array_keys(self::STATUS_LABELS))
            ->when($serviceType !== null, fn ($query) => $query->where('service_type', $serviceType))
            ->with(['issuedDocuments' => fn ($query) => $query
                ->select('id', 'service_request_id', 'version', 'expires_at', 'revoked_at')
                ->latest('version'), 'originalIssuedDocument:id,replaced_by'])
            ->latest('id')
            ->get(['id', 'service_type', 'status', 'request_type', 'original_issued_document_id']);

        $blockers = collect();

        foreach ($requests as $request) {
            if ($blockers->has($request->service_type)) {
                continue;
            }

            $message = $this->blockingMessage($request);

            if ($message !== null) {
                $blockers->put($request->service_type, ['request' => $request, 'message' => $message]);
            }
        }

        return $blockers;
    }

    private function blockingMessage(ServiceRequest $request): ?string
    {
        $name = $request->serviceTitle();

        if ($request->isReissue() && $request->status === ServiceRequest::APPROVED
            && $request->originalIssuedDocument?->replaced_by === null) {
            return "Your {$name} reissue is still awaiting blockchain confirmation. You can't submit another one yet.";
        }

        if ($request->status !== ServiceRequest::APPROVED || $request->issuedDocuments->isEmpty()) {
            $status = self::STATUS_LABELS[$request->status];

            return "Your {$name} request is still being processed (Status: {$status}). You can't submit another one yet.";
        }

        $document = $request->issuedDocuments->first(
            fn (IssuedDocument $document): bool => $document->isValid() && ! $document->isExpired()
        );

        if ($document === null) {
            return null;
        }

        $expiry = $document->expires_at?->setTimezone('Asia/Manila')->format('F j, Y');

        return $expiry === null
            ? "You already have an active {$name}. No expiry date is recorded."
            : "You already have an active {$name}. You can request again after it expires on {$expiry}.";
    }
}
