<?php

namespace App\Services;

use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Generates, stores, and versions issued certificate PDFs. */
class DocumentIssuer
{
    private const DISK = 'supabase';

    public static function usesSanLuisTemplate(string $type): bool
    {
        return in_array($type, [
            ServiceRequest::BUSINESS_CLEARANCE,
            ServiceRequest::BARANGAY_CLEARANCE,
            ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            ServiceRequest::CERTIFICATE_OF_RESIDENCY,
            ServiceRequest::COMMUNITY_TAX_CERTIFICATE,
        ], true);
    }

    /** Approves a Processing request and issues version 1. */
    public function issue(
        ServiceRequest $serviceRequest,
        ?CarbonInterface $expiresAt = null,
        ?int $processorId = null,
        ?int $discountId = null,
        ?int $expectedFee = null
    ): IssuedDocument {
        return $this->locked($serviceRequest, function (ServiceRequest $application, ?string &$uploadedPath) use ($expiresAt, $processorId, $discountId, $expectedFee) {
            if ($processorId !== null && (int) $application->processed_by !== $processorId && ! User::find($processorId)?->isAdmin()) {
                throw new RuntimeException('Only the assigned reviewer or an administrator can approve this application.');
            }
            if ($existing = $this->activeDocument($application)) {
                if ($application->status === ServiceRequest::APPROVED) {
                    return $existing;
                }

                throw new RuntimeException('An issued document already exists for this application.');
            }
            if ($application->status !== ServiceRequest::PROCESSING) {
                throw new RuntimeException('Only applications under review can be approved.');
            }

            if ($application->isReissue()) {
                $original = $application->originalIssuedDocument()->lockForUpdate()->first();
                if (! $original || ! $original->isValid() || $original->replaced_by !== null) {
                    throw new RuntimeException('The original document is no longer available for replacement.');
                }
                $this->assertPermitMode($original);
            }

            $fee = (int) \App\Models\ServiceFee::where('service_type',$application->service_type)->sharedLock()->value('amount');
            if ($expectedFee !== null && $fee !== $expectedFee) {
                throw \Illuminate\Validation\ValidationException::withMessages(['expected_fee'=>'The service fee changed. Review the new amount before approval.']);
            }
            $application->original_fee = $application->total_due = $fee;
            $application->payment_status = $fee ? 'unpaid' : 'free';
            if ($fee > \App\Models\Discount::SENIOR_PRICE && $application->qualifiesForSeniorCedula()) {
                if ($discountId !== null) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['discount_id' => 'The senior Cedula rate is automatic and cannot be combined with another discount.']);
                }
                app(PaymentService::class)->applySeniorCedula($application);
            } elseif ($discountId !== null) {
                if (!$processorId || !User::find($processorId)?->hasPermission('permits.payments')) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['discount_id'=>'You cannot apply discounts.']);
                }
                app(PaymentService::class)->applyToLockedRequest($application,$discountId);
            }

            $documentNumber = $application->permit_number ?? ServiceRequest::generatePermitNumber();

            $document = $this->createDocument(
                $application,
                $documentNumber,
                1,
                $uploadedPath,
                'The PDF could not be stored.',
                $expiresAt
            );

            $application->update([
                'status' => ServiceRequest::APPROVED,
                'approved_at' => now(),
                'permit_number' => $documentNumber,
                'rejection_reason' => null,
            ]);

            $application->issuedDocuments()->save($document);

            return $document;
        });
    }

    /** Issues a new version of an approved request's document and revokes the old one. */
    public function reissue(ServiceRequest $serviceRequest, ?CarbonInterface $expiresAt = null): IssuedDocument
    {
        return $this->locked($serviceRequest, function (ServiceRequest $application, ?string &$uploadedPath) use ($expiresAt) {
            if ($application->status !== ServiceRequest::APPROVED) {
                throw new RuntimeException('Only approved applications can be reissued.');
            }

            $previous = $this->activeDocument($application);

            if (! $previous) {
                throw new RuntimeException('No active document is available for reissuance.');
            }

            if (ServiceRequestEligibility::activeReissue($previous)
                || ($application->isReissue() && $application->originalIssuedDocument?->replaced_by === null)) {
                throw new RuntimeException('A citizen reissue is already in progress.');
            }

            return $this->replaceDocument($application, $previous, $uploadedPath, $expiresAt);
        });
    }

    /**
     * Runs the callback in a transaction on the locked request.
     * If anything fails, the PDF uploaded by the callback is deleted.
     */
    private function locked(ServiceRequest $serviceRequest, callable $callback): IssuedDocument
    {
        $uploadedPath = null;

        try {
            return DB::transaction(function () use ($serviceRequest, $callback, &$uploadedPath) {
                $application = ServiceRequest::whereKey($serviceRequest->id)->lockForUpdate()->firstOrFail();

                return $callback($application, $uploadedPath);
            });
        } catch (Throwable $e) {
            if ($uploadedPath !== null) {
                try {
                    Storage::disk(self::DISK)->delete($uploadedPath);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $e;
        }
    }

    /** Latest non-revoked document, locked for update. */
    private function activeDocument(ServiceRequest $application): ?IssuedDocument
    {
        return $application->issuedDocuments()
            ->whereNull('revoked_at')
            ->lockForUpdate()
            ->latest('version')
            ->first();
    }

    /** Issues the next version of a document and revokes the previous one. */
    private function replaceDocument(
        ServiceRequest $application,
        IssuedDocument $previous,
        ?string &$uploadedPath,
        ?CarbonInterface $expiresAt = null
    ): IssuedDocument {
        $document = $this->createDocument(
            $application,
            $previous->document_number,
            $previous->version + 1,
            $uploadedPath,
            'The replacement PDF could not be stored.',
            $expiresAt
        );

        $application->issuedDocuments()->save($document);
        $previous->update([
            'revoked_at' => $document->issued_at,
            'replaced_by' => $document->id,
        ]);

        return $document;
    }

    private function assertPermitMode(IssuedDocument $document): void
    {
        $mode = config('app.permit_mode');
        if (! in_array($mode, ['beta', 'official'], true) || $document->isBeta() !== ($mode === 'beta')) {
            throw new RuntimeException('The document does not match the configured permit mode.');
        }
        if ($document->isBeta() && ! in_array(config('blockchain.network'), ['sepolia', 'live'], true)) {
            throw new RuntimeException('Beta permits require Sepolia.');
        }
    }

    /** Builds the document record, renders the PDF and stores it. Does not save the record. */
    private function createDocument(
        ServiceRequest $application,
        string $documentNumber,
        int $version,
        ?string &$uploadedPath,
        string $storeError,
        ?CarbonInterface $expiresAt = null
    ): IssuedDocument {
        $issuedAt = now();
        $documentUuid = (string) Str::uuid();

        $document = new IssuedDocument([
            'document_uuid' => $documentUuid,
            'document_number' => $documentNumber,
            'version' => $version,
            'disk' => self::DISK,
            'file_path' => "issued-documents/{$documentUuid}.pdf",
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'qr_code_generated_at' => $issuedAt,
        ]);

        $this->assertPermitMode($document);
        $document->canonical_fields = PermitFields::snapshot($document, $application);

        $details = $application->details ?? [];
        $template = self::usesSanLuisTemplate($application->service_type) ? 'permits.san-luis' : 'permits.pdf';

        File::ensureDirectoryExists(config('dompdf.options.temp_dir'));
        $pdfContent = Pdf::loadView($template, [
            'type' => $application->service_type,
            'name' => $application->applicant_name,
            'age' => $application->age,
            'address' => $application->address,
            'nationality' => $details['nationality'] ?? '________',
            'purposeText' => $application->purpose,
            'details' => $details,
            'application' => $application,
            'document' => $document,
            'documentTitle' => $application->serviceTitle(),
            'issuedAt' => $issuedAt,
            'qrCode' => $this->qrCodeDataUri($documentUuid),
        ])->output();

        // Hash is checked again before every print
        $document->file_hash = hash('sha256', $pdfContent);

        // Remember the path so the caller can delete it if the transaction fails
        $uploadedPath = $document->file_path;

        if (! Storage::disk(self::DISK)->put($uploadedPath, $pdfContent)) {
            throw new RuntimeException($storeError);
        }

        return $document;
    }

    /** QR code that links to the public verification page. */
    private function qrCodeDataUri(string $documentUuid): string
    {
        $verificationUrl = rtrim(config('app.url'), '/')
            .route('permits.verify.form', ['ref' => $documentUuid], false);

        return (new Builder(writer: new PngWriter, data: $verificationUrl, size: 120, margin: 4))
            ->build()
            ->getDataUri();
    }
}
