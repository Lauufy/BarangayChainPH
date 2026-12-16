<?php

namespace App\Http\Controllers\Citizen;

use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\IssuedPdfPreview;
use App\Services\ServiceRequestEligibility;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

// Lists a citizen's applications and issued documents, and handles printing and cancelling.
class ServiceRequestController extends Controller
{
    // Requests that are not yet approved.
    public function applications(Request $request): View
    {
        if (! $request->boolean('full')) {
            return view('citizen.applications.index', ['fullPage' => false]);
        }

        return view('citizen.applications.index', [
            'fullPage' => true,
            'applications' => $this->applicationsData($request),
        ]);
    }

    public function applicationsSection(Request $request): View
    {
        return view('citizen.applications.partials.table', [
            'applications' => $this->applicationsData($request),
        ]);
    }

    private function applicationsData(Request $request): LengthAwarePaginator
    {
        $applications = $this->ownedRequests($request)
            ->with('ticket')
            ->where('status', '!=', ServiceRequest::APPROVED)
            ->paginate(10)
            ->setPath(route('citizen.applications'));

        if ($request->boolean('full')) {
            $applications->appends(['full' => 1]);
        }

        return $applications;
    }

    // Approved requests (the issued documents).
    public function documents(Request $request): View
    {
        if (! $request->boolean('full')) {
            return view('citizen.documents.index', ['fullPage' => false]);
        }

        return view('citizen.documents.index', [
            'fullPage' => true,
            'documents' => $this->documentsData($request),
        ]);
    }

    public function documentsSection(Request $request): View
    {
        return view('citizen.documents.partials.table', [
            'documents' => $this->documentsData($request),
        ]);
    }

    private function documentsData(Request $request): LengthAwarePaginator
    {
        $documents = $this->ownedRequests($request)
            ->with(['ticket', 'issuedDocuments.blockchainRecord'])
            ->where('status', ServiceRequest::APPROVED)
            ->paginate(10)
            ->setPath(route('citizen.documents'));

        if ($request->boolean('full')) {
            $documents->appends(['full' => 1]);
        }

        return $documents;
    }

    public function previewDocument(Request $request, ServiceRequest $serviceRequest, IssuedPdfPreview $preview, ServiceRequestEligibility $eligibility): View
    {
        $this->authorizeVisibility($request->user(), $serviceRequest);
        abort_unless($serviceRequest->status === ServiceRequest::APPROVED, 404);

        abort_unless($serviceRequest->paymentCleared(), 403);
        $document = $this->currentDocument($serviceRequest);
        $replacement = $document === null
            ? $serviceRequest->issuedDocuments()->latest('version')->first()?->replacement
            : null;
        $anchor = $document?->blockchainRecord;
        $confirmed = $anchor?->recorded_at && $anchor->revoked_at === null;
        $issuanceHash = filled($anchor?->tx_hash) ? $anchor->tx_hash : null;
        $pdfReady = false;
        $pages = [];

        if ($confirmed) {
            try {
                $fileContents = $this->verifiedPdfContents($document);
                if ($fileContents !== null) {
                    $pdfReady = true;
                    $pages = $preview->render($fileContents);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $auditNote = match (true) {
            $pages !== [] => 'Viewed permit preview for '.$document->document_number,
            $confirmed => 'The issued PDF could not be previewed.',
            default => 'Viewed request details while awaiting document clearance.',
        };

        app(AuditLogger::class)->log(
            $confirmed && $pages === [] ? 'document_preview_blocked' : 'document_preview_viewed',
            $serviceRequest,
            note: $auditNote,
        );

        $citizen = $request->user();
        $showReissue = $confirmed && ($serviceRequest->serviceConfig()['allow_reissue'] ?? false) && $citizen->isIdentityVerified();

        return view('citizen.documents.partials.preview', [
            'application' => $serviceRequest,
            'permit' => $confirmed ? $document : null,
            'issuanceState' => $anchor?->recorded_at !== null ? 'confirmed' : ($anchor?->issuanceState() ?? 'pending'),
            'issuanceNetwork' => $anchor?->anchorNetwork(),
            'issuanceHash' => $issuanceHash,
            'issuanceUrl' => $anchor?->transactionUrl($issuanceHash),
            'pdfReady' => $pdfReady,
            'pages' => $pages,
            'replacement' => $replacement,
            'reissueStatus' => $showReissue ? $eligibility->reissueStatus($citizen, $document) : null,
        ]);
    }

    public function showApplication(Request $request, ServiceRequest $serviceRequest): View
    {
        $this->authorizeVisibility($request->user(), $serviceRequest);

        $directOwner = $serviceRequest->user_id === $request->user()->id;
        $ticket = $directOwner ? $serviceRequest->ticket : null;

        return view('citizen.applications.review', [
            'application' => $serviceRequest,
            'blockchainConfirmed' => $serviceRequest->hasConfirmedDocument(),
            'replacement' => $serviceRequest->status === ServiceRequest::APPROVED
                ? $serviceRequest->issuedDocuments()->latest('version')->first()?->replacement
                : null,
            'documentTitle' => $serviceRequest->serviceTitle(),
            'ticket' => $ticket,
            'directOwner' => $directOwner,
            'recentMessages' => $ticket?->messages()->latest()->take(3)->get()->reverse(),
        ]);
    }

    public function printApplication(Request $request, ServiceRequest $serviceRequest): Response|RedirectResponse
    {
        $walkInPrint = $request->routeIs('admin.permits.walk-in.print');
        $staffPrint = $walkInPrint || $request->routeIs('admin.permits.print');
        abort_unless($staffPrint || $request->user(), 403);

        if ($walkInPrint) {
            abort_unless($serviceRequest->submission_channel === 'walk_in', 404);
            abort_unless(
                $request->user()->hasPermission('permits.walk-in')
                    && ($request->user()->isAdmin() || (int) $serviceRequest->submitted_by === (int) $request->user()->id),
                403
            );
        }

        $documentUuid = $request->validate(['document_uuid' => 'nullable|uuid'])['document_uuid'] ?? null;

        try {
            $printData = $this->recordPrint($request, $serviceRequest, $staffPrint ? null : $request->user(), $documentUuid);
        } catch (HttpException $e) {
            // Logged here because the transaction rolls back anything written inside it.
            if ($e->getStatusCode() === 409) {
                app(AuditLogger::class)->log(
                    'document_integrity_failed',
                    $serviceRequest,
                    note: 'Stored certificate PDF did not match its issued SHA-256 hash.'
                );
            }

            throw $e;
        }

        if ($printData === null) {
            $message = 'This certificate cannot be downloaded because its stored PDF or QR code is unavailable. Please contact the barangay office for assistance.';

            return $request->expectsJson()
                ? response(['message' => $message], 404)
                : back()->with('error', $message);
        }

        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $printData['document']->document_number);

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}.pdf\"",
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (! $staffPrint) {
            $headers['X-Downloads-Remaining'] = (string) $printData['downloadsRemaining'];
        }

        return response($printData['fileContents'], 200, $headers);
    }

    public function cancelApplication(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $this->authorizeOwner($request, $serviceRequest);

        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $cancelled = DB::transaction(function () use ($serviceRequest, $data) {
            $locked = $this->lock($serviceRequest);

            if (! $locked->isCancellable()) {
                return false;
            }

            $locked->update([
                'status' => ServiceRequest::CANCELLED,
                'cancellation_reason' => $data['cancellation_reason'],
                'cancelled_at' => now(),
                'permit_number' => null,
                'rejection_reason' => null,
            ]);

            $locked->ticket?->postSystemMessage('This request was canceled.', close: true);

            return true;
        });

        $redirect = redirect()->route('citizen.applications.show', $serviceRequest);

        return $cancelled
            ? $redirect->with('success', 'Your application was canceled successfully.')
            : $redirect->withErrors([
                'cancellation_reason' => 'This application can only be canceled while pending and within two hours of submission.',
            ]);
    }

    // Helpers

    private function ownedRequests(Request $request): Builder
    {
        return ServiceRequest::query()->visibleToCitizen($request->user())->latest();
    }

    private function authorizeVisibility(User $user, ServiceRequest $serviceRequest): void
    {
        abort_unless(ServiceRequest::query()->visibleToCitizen($user)->whereKey($serviceRequest->id)->exists(), 404);
    }

    private function authorizeOwner(Request $request, ServiceRequest $serviceRequest): void
    {
        abort_unless($serviceRequest->user_id === $request->user()->id, 404);
    }

    private function lock(ServiceRequest $serviceRequest): ServiceRequest
    {
        return ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();
    }

    // Locks the request, checks the printable document and counts the print.
    private function recordPrint(Request $request, ServiceRequest $serviceRequest, ?User $citizen, ?string $documentUuid): ?array
    {
        return DB::transaction(function () use ($request, $serviceRequest, $citizen, $documentUuid) {
            $locked = $this->lock($serviceRequest);
            $staffPrint = $citizen === null;
            if ($citizen !== null) {
                $this->authorizeVisibility($citizen, $locked);
            }

            abort_unless($locked->paymentCleared(), 403);
            $printData = $this->printableDocument($locked, $staffPrint);

            if ($printData === null) {
                app(AuditLogger::class)->log(
                    'document_print_blocked',
                    $locked,
                    note: 'The stored certificate PDF or QR code is unavailable.'
                );

                return null;
            }

            abort_if($documentUuid !== null && $printData['document']->document_uuid !== $documentUuid,
                412, 'This document has changed. Reopen the preview and try again.');

            if ($printData['document']->isBeta()) {
                $request->validate(['beta_acknowledged' => 'accepted'], [
                    'beta_acknowledged.accepted' => 'Confirm printing or downloading this test record.',
                ]);
            }

            if (! $staffPrint) {
                $locked->increment('print_count');
                $printData['downloadsRemaining'] = $locked->printsRemaining();
            }

            app(AuditLogger::class)->log(
                'document_pdf_released',
                $locked,
                note: $staffPrint ? 'Staff print of '.$printData['document']->document_number : 'PDF download #'.$locked->print_count.' of '.$printData['document']->document_number
            );

            return $printData;
        });
    }

    // Returns the latest active PDF after checking status, print limit, file and hash.
    private function printableDocument(ServiceRequest $serviceRequest, bool $staffPrint = false): ?array
    {
        abort_unless($serviceRequest->status === ServiceRequest::APPROVED, 404);
        abort_unless($staffPrint || $serviceRequest->canPrint(), 403, 'This permit has reached its PDF download limit.');

        $document = $this->currentDocument($serviceRequest);
        if (! $document || ($fileContents = $this->verifiedPdfContents($document, $staffPrint)) === null) {
            return null;
        }

        abort_unless($document->blockchainRecord?->recorded_at && ! $document->blockchainRecord->revoked_at,
            423, 'This permit is awaiting blockchain confirmation.');

        return [
            'document' => $document,
            'fileContents' => $fileContents,
        ];
    }

    private function currentDocument(ServiceRequest $serviceRequest): ?IssuedDocument
    {
        return $serviceRequest->issuedDocuments()->with('blockchainRecord')->whereNull('revoked_at')->latest('version')->first();
    }

    private function verifiedPdfContents(IssuedDocument $document, bool $staffPrint = false): ?string
    {
        if ($document->qr_code_generated_at === null || blank($document->file_path)) {
            return null;
        }

        $storage = Storage::disk($document->disk);
        if (! $storage->exists($document->file_path)) {
            return null;
        }

        abort_if($staffPrint && $document->isExpired(), 409, 'This permit is no longer valid.');

        $fileContents = $storage->get($document->file_path);
        if ($fileContents === null) {
            return null;
        }

        // The stored file must match the hash saved when it was issued.
        abort_unless(
            filled($document->file_hash) && hash_equals($document->file_hash, hash('sha256', $fileContents)),
            409,
            'The document failed its integrity check. Please contact the barangay office.'
        );

        return $fileContents;
    }
}
