<?php

namespace Tests\Feature\Verification;

use App\Models\AuditLog;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentIssuer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfDocument;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Covers certificate issuance, PDF delivery, and verification integration. */
class PermitWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Support\WithWaivedFee;

    #[DataProvider('sanLuisCertificateTypes')]
    public function test_permits_issue_a_single_page_with_the_san_luis_layout(string $type): void
    {
        config(['app.permit_mode' => 'beta']);
        Storage::fake('supabase');

        $application = ServiceRequest::create([
            'user_id' => User::factory()->create(['role' => 'citizen'])->id,
            'reference_number' => 'BRGY-20261211-0001',
            'service_type' => $type,
            'applicant_name' => 'Sample Resident',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 30,
            'purpose' => $type === ServiceRequest::CERTIFICATE_OF_RESIDENCY ? 'Employment' : 'Community tax certificate for Teacher',
            'details' => ['nationality' => 'Filipino', 'occupation' => 'Teacher', 'annual_income' => '50000'],
            'status' => ServiceRequest::PROCESSING,
        ]);

        $this->waiveFixtureFee($application);
        $document = app(DocumentIssuer::class)->issue($application);
        $pdf = Storage::disk('supabase')->get($document->file_path);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertMatchesRegularExpression('/^PERMIT-BETA-\d{8}-[A-Z0-9]{8}$/', $document->document_number);
        $this->assertSame($document->document_number, $document->canonical_fields['number']);
        $this->assertSame(1, preg_match_all('/\/Type \/Page\b/', $pdf));
        $this->assertGreaterThanOrEqual(3, substr_count($pdf, '/Subtype /Image'));
        $this->assertSame(hash('sha256', $pdf), $document->file_hash);
    }

    public static function sanLuisCertificateTypes(): array
    {
        return [
            'business clearance' => [ServiceRequest::BUSINESS_CLEARANCE],
            'barangay clearance' => [ServiceRequest::BARANGAY_CLEARANCE],
            'indigency' => [ServiceRequest::CERTIFICATE_OF_INDIGENCY],
            'residency' => [ServiceRequest::CERTIFICATE_OF_RESIDENCY],
            'cedula' => [ServiceRequest::COMMUNITY_TAX_CERTIFICATE],
        ];
    }

    public function test_issued_document_qr_uses_the_active_environment_host(): void
    {
        config(['app.permit_mode' => 'beta']);
        Storage::fake('supabase');
        URL::forceRootUrl('https://barangay.example');
        URL::forceScheme('https');
        config(['app.url' => 'https://barangay.example']);

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261030-0007',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $pdf = \Mockery::mock(DomPdfDocument::class);
        $pdf->shouldReceive('output')
            ->once()
            ->andReturn('%PDF-qr-environment-test');

        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $template, array $data): bool {
                $this->assertSame('permits.san-luis', $template);
                $html = view($template, $data)->render();
                $this->assertStringContainsString('NOT VALID FOR OFFICIAL TRANSACTIONS', $html);
                $this->assertStringNotContainsString('OFFICIAL DOCUMENT OF BARANGAY SAN LUIS', $html);
                $this->assertMatchesRegularExpression(
                    '/<header>.*PERMIT NUMBER:\s*<strong>'.preg_quote($data['document']->document_number, '/').'<\/strong>.*<\/header>/sU',
                    $html,
                );
                $this->assertStringNotContainsString($data['application']->reference_number, $html);

                $verificationUrl = route('permits.verify.form', [
                    'ref' => $data['document']->document_uuid,
                ]);
                $this->assertStringStartsWith('https://barangay.example/', $verificationUrl);

                $expectedQrCode = (new Builder(
                    writer: new PngWriter,
                    data: $verificationUrl,
                    size: 120,
                    margin: 4
                ))->build()->getDataUri();

                $this->assertSame($expectedQrCode, $data['qrCode']);

                return true;
            })
            ->andReturn($pdf);

        $this->waiveFixtureFee($application);
        $document = app(DocumentIssuer::class)->issue($application);

        $this->assertTrue(Storage::disk('supabase')->exists($document->file_path));
    }

    public function test_pending_application_can_be_approved_with_an_authenticated_pdf(): void
    {
        config(['app.permit_mode' => 'beta']);
        Storage::fake('supabase');

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261030-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $this->waiveFixtureFee($application);
        $document = app(DocumentIssuer::class)->issue($application);

        $this->assertInstanceOf(IssuedDocument::class, $document);

        $this->assertDatabaseHas('service_requests', [
            'id' => $application->id,
            'status' => ServiceRequest::APPROVED,
            'permit_number' => $document->document_number,
        ]);
        $this->assertNotNull($application->fresh()->approved_at);

        $this->assertDatabaseHas('issued_documents', [
            'id' => $document->id,
            'service_request_id' => $application->id,
            'document_uuid' => $document->document_uuid,
            'version' => 1,
        ]);

        $this->assertTrue(Storage::disk('supabase')->exists($document->file_path));

        $pdfContent = Storage::disk('supabase')->get($document->file_path);

        $this->assertStringStartsWith('%PDF', $pdfContent);

        $this->assertSame(
            hash('sha256', $pdfContent),
            $document->file_hash
        );

        $this->assertStringContainsString('/Subtype /Image', $pdfContent);
        $this->actingAs($user)->get(route('citizen.applications.print', $application))->assertRedirect(route('citizen.documents'));
        $this->assertEquals(0, $application->fresh()->print_count);
        $this->post(route('citizen.applications.print', $application))->assertStatus(423);
        $this->assertSame(0, $application->fresh()->print_count);
        $document->blockchainRecord()->create(['recorded_at' => now(), 'tx_hash' => '0x'.str_repeat('a', 64)]);
        $this->postJson(route('citizen.applications.print', $application))
            ->assertUnprocessable()->assertJsonValidationErrors('beta_acknowledged');
        $this->assertSame(0, $application->fresh()->print_count);
        $this->post(route('citizen.applications.print', $application), ['beta_acknowledged' => '1'])
            ->assertDownload($document->document_number.'.pdf')
            ->assertContent($pdfContent);
        $this->assertNotNull($document->qr_code_generated_at);
        $this->assertNull($document->revoked_at);
    }

    public function test_staff_prints_valid_issued_pdf_without_consuming_the_citizens_print_allowance(): void
    {
        Storage::fake('supabase');

        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.print'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $approvedAt = now()->subDay();
        $application = ServiceRequest::factory()->for($citizen, 'user')->create([
            'status' => ServiceRequest::APPROVED,
            'permit_number' => 'PERMIT-STAFF-PRINT',
            'approved_at' => $approvedAt,
            'print_count' => 2,
            'print_limit' => 2,
        ]);
        $fileContents = '%PDF-staff-print';
        $filePath = 'issued-documents/staff-print.pdf';
        Storage::disk('supabase')->put($filePath, $fileContents);
        $issuedAt = now()->subDay();
        $expiresAt = now()->addYear();
        $document = $application->issuedDocuments()->create([
            'document_uuid' => (string) Str::uuid(),
            'document_number' => 'PERMIT-STAFF-PRINT',
            'version' => 1,
            'disk' => 'supabase',
            'file_path' => $filePath,
            'file_hash' => hash('sha256', $fileContents),
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'qr_code_generated_at' => $issuedAt,
        ]);
        $document->blockchainRecord()->create([
            'recorded_at' => $issuedAt,
            'tx_hash' => '0x'.str_repeat('a', 64),
        ]);
        $requestBefore = (array) DB::table('service_requests')
            ->where('id', $application->id)
            ->first(['status', 'permit_number', 'approved_at', 'print_count', 'print_limit']);
        $documentBefore = (array) DB::table('issued_documents')
            ->where('id', $document->id)
            ->first(['version', 'file_path', 'file_hash', 'issued_at', 'expires_at', 'qr_code_generated_at', 'revoked_at']);

        $this->actingAs($staff)
            ->post(route('admin.permits.print', $application))
            ->assertDownload('PERMIT-STAFF-PRINT.pdf')
            ->assertContent($fileContents);

        $this->assertSame($requestBefore, (array) DB::table('service_requests')
            ->where('id', $application->id)
            ->first(['status', 'permit_number', 'approved_at', 'print_count', 'print_limit']));
        $this->assertSame($documentBefore, (array) DB::table('issued_documents')
            ->where('id', $document->id)
            ->first(['version', 'file_path', 'file_hash', 'issued_at', 'expires_at', 'qr_code_generated_at', 'revoked_at']));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document_pdf_released',
            'subject_type' => ServiceRequest::class,
            'subject_id' => (string) $application->id,
        ]);
    }

    public function test_print_limit_action_does_not_grant_official_print_access(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.print-limit'],
        ]);
        $application = ServiceRequest::factory()->create([
            'status' => ServiceRequest::APPROVED,
            'print_count' => 1,
            'print_limit' => 2,
        ]);

        $this->actingAs($staff)
            ->patch(route('admin.permits.print-limit.update', $application), ['print_limit' => 4])
            ->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success', 'The permit print limit was updated.');
        $this->assertSame(4, $application->fresh()->print_limit);
        $this->post(route('admin.permits.print', $application))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
    }

    public function test_printing_a_legacy_document_without_a_qr_does_not_regenerate_it(): void
    {
        Storage::fake('supabase');

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261030-0006',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $this->waiveFixtureFee($application);
        $legacyDocument = app(DocumentIssuer::class)->issue($application);
        $legacyPdf = '%PDF-legacy-document-without-qr';

        Storage::disk('supabase')->put($legacyDocument->file_path, $legacyPdf);
        $legacyDocument->update([
            'file_hash' => hash('sha256', $legacyPdf),
            'qr_code_generated_at' => null,
        ]);

        $response = $this->actingAs($user)
            ->from(route('citizen.applications.show', $application))
            ->post(route('citizen.applications.print', $application));

        $response->assertRedirect(route('citizen.applications.show', $application))
            ->assertSessionHas('error', 'This certificate cannot be downloaded because its stored PDF or QR code is unavailable. Please contact the barangay office for assistance.');

        $this->assertDatabaseCount('issued_documents', 1);
        $this->assertNull($legacyDocument->fresh()->revoked_at);
        $this->assertNull($legacyDocument->fresh()->qr_code_generated_at);
        $this->assertSame(0, $application->fresh()->print_count);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document_print_blocked',
            'subject_type' => ServiceRequest::class,
            'subject_id' => (string) $application->id,
        ]);
    }

    public function test_printing_a_document_with_a_missing_pdf_is_blocked_and_audited(): void
    {
        Storage::fake('supabase');

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);
        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261106-0008',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $this->waiveFixtureFee($application);
        $document = app(DocumentIssuer::class)->issue($application);
        Storage::disk('supabase')->delete($document->file_path);

        $this->actingAs($user)
            ->from(route('citizen.applications.show', $application))
            ->post(route('citizen.applications.print', $application))
            ->assertRedirect(route('citizen.applications.show', $application))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('issued_documents', 1);
        $this->assertNull($document->fresh()->revoked_at);
        $this->assertSame(0, $application->fresh()->print_count);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document_print_blocked',
            'subject_type' => ServiceRequest::class,
            'subject_id' => (string) $application->id,
        ]);
    }

    public function test_issuing_the_same_application_twice_does_not_create_duplicate_documents(): void
    {
        Storage::fake('supabase');

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261030-0002',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $issuer = app(DocumentIssuer::class);

        $this->waiveFixtureFee($application);
        $firstDocument = $issuer->issue($application);

        $this->assertDatabaseCount('issued_documents', 1);

        $secondDocument = $issuer->issue($application);

        $this->assertSame(
            $firstDocument->id,
            $secondDocument->id
        );

        $this->assertDatabaseCount('issued_documents', 1);
    }

    public function test_failed_pdf_upload_does_not_approve_application_or_create_document(): void
    {
        $disk = \Mockery::mock(FilesystemAdapter::class);

        $disk->shouldReceive('put')
            ->once()
            ->withArgs(
                fn ($path, $content) => str_starts_with($path, 'issued-documents/')
                    && str_ends_with($path, '.pdf')
                    && str_starts_with($content, '%PDF')
            )
            ->andReturn(false);

        $disk->shouldReceive('delete')
            ->once()
            ->withArgs(
                fn ($path) => str_starts_with($path, 'issued-documents/')
                    && str_ends_with($path, '.pdf')
            )
            ->andReturn(true);

        Storage::shouldReceive('disk')
            ->with('supabase')
            ->andReturn($disk);

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261030-0003',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        try {
            $this->waiveFixtureFee($application);
            app(DocumentIssuer::class)->issue($application);

            $this->fail('The issuance should fail when PDF storage fails.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'The PDF could not be stored.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseHas('service_requests', [
            'id' => $application->id,
            'status' => ServiceRequest::PROCESSING,
        ]);

        $this->assertDatabaseCount('issued_documents', 0);
    }

    public function test_a_mode_switch_cannot_reclassify_or_replace_a_beta_permit(): void
    {
        Storage::fake('supabase');
        config(['app.permit_mode' => 'beta']);
        $application = ServiceRequest::factory()->create(['status' => ServiceRequest::PROCESSING]);
        $issuer = app(DocumentIssuer::class);
        $this->waiveFixtureFee($application);
        $original = $issuer->issue($application);
        config(['app.permit_mode' => 'official']);

        try {
            $issuer->reissue($application);
            $this->fail('Cross-mode reissuance must be rejected.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('permit mode', $error->getMessage());
        }

        $this->assertTrue($original->refresh()->isBeta());
        $this->assertNull($original->revoked_at);
        $this->assertSame(1, $application->issuedDocuments()->count());
        $this->assertSame($original->file_hash, hash('sha256', Storage::disk('supabase')->get($original->file_path)));
    }

    public function test_beta_cannot_issue_on_mainnet_even_when_writes_are_enabled(): void
    {
        Storage::fake('supabase');
        config(['app.permit_mode' => 'beta', 'blockchain.network' => 'mainnet', 'blockchain.mainnet_writes_enabled' => true]);
        $application = ServiceRequest::factory()->create(['status' => ServiceRequest::PROCESSING]);
        $this->expectExceptionMessage('Beta permits require Sepolia.');
        $this->waiveFixtureFee($application);
        app(DocumentIssuer::class)->issue($application);
    }

    public function test_approved_application_can_be_reissued_with_a_new_document_version(): void
    {
        Storage::fake('supabase');

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261030-0004',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $issuer = app(DocumentIssuer::class);

        // Generate the original document.
        $this->waiveFixtureFee($application);
        $originalDocument = $issuer->issue($application);

        // Reissue the approved application.
        $newDocument = $issuer->reissue($application);

        $this->assertNotSame(
            $originalDocument->document_uuid,
            $newDocument->document_uuid
        );

        $this->assertSame(
            $originalDocument->document_number,
            $newDocument->document_number
        );

        $this->assertSame(2, $newDocument->version);

        $this->assertNotNull($originalDocument->fresh()->revoked_at);
        $this->assertNull($newDocument->fresh()->revoked_at);

        // Both PDF files must remain stored.
        $this->assertTrue(
            Storage::disk('supabase')->exists($originalDocument->file_path)
        );

        $this->assertTrue(
            Storage::disk('supabase')->exists($newDocument->file_path)
        );

        $newPdfContent = Storage::disk('supabase')->get(
            $newDocument->file_path
        );

        $this->assertStringStartsWith('%PDF', $newPdfContent);

        $this->assertSame(
            hash('sha256', $newPdfContent),
            $newDocument->file_hash
        );

        $this->assertDatabaseHas('issued_documents', [
            'id' => $originalDocument->id,
            'version' => 1,
        ]);

        $this->assertDatabaseHas('issued_documents', [
            'id' => $newDocument->id,
            'version' => 2,
            'revoked_at' => null,
        ]);
        $revocationAudit = AuditLog::query()
            ->where('subject_type', IssuedDocument::class)
            ->where('subject_id', (string) $originalDocument->id)
            ->where('action', 'issued_documents.updated')
            ->firstOrFail();
        $this->assertNull($revocationAudit->old_values['revoked_at']);
        $this->assertNotNull($revocationAudit->new_values['revoked_at']);
        $creationAudit = AuditLog::query()
            ->where('subject_type', IssuedDocument::class)
            ->where('subject_id', (string) $newDocument->id)
            ->where('action', 'issued_documents.created')
            ->firstOrFail();
        $this->assertSame(2, $creationAudit->new_values['version']);

        $this->assertDatabaseHas('service_requests', [
            'id' => $application->id,
            'status' => ServiceRequest::APPROVED,
            'permit_number' => $originalDocument->document_number,
        ]);

        $this->assertDatabaseCount('issued_documents', 2);
    }

    public function test_failed_reissuance_keeps_the_previous_document_valid(): void
    {
        Storage::fake('supabase');

        $user = User::factory()->create([
            'role' => 'citizen',
        ]);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261030-0005',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $issuer = app(DocumentIssuer::class);

        // Issue the original document successfully.
        $this->waiveFixtureFee($application);
        $originalDocument = $issuer->issue($application);

        $originalPath = $originalDocument->file_path;

        // Simulate a failed upload for the replacement PDF.
        $disk = \Mockery::mock(FilesystemAdapter::class);

        $disk->shouldReceive('put')
            ->once()
            ->andReturn(false);

        $disk->shouldReceive('delete')
            ->once()
            ->withArgs(
                fn ($path) => str_starts_with($path, 'issued-documents/')
                    && str_ends_with($path, '.pdf')
                    && $path !== $originalPath
            )
            ->andReturn(true);

        Storage::shouldReceive('disk')
            ->with('supabase')
            ->andReturn($disk);

        try {
            $issuer->reissue($application);

            $this->fail('Reissuance should fail when PDF storage fails.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'The replacement PDF could not be stored.',
                $exception->getMessage()
            );
        }

        // The original document must remain valid.
        $this->assertNull($originalDocument->fresh()->revoked_at);

        $this->assertDatabaseCount('issued_documents', 1);

        $this->assertDatabaseHas('service_requests', [
            'id' => $application->id,
            'status' => ServiceRequest::APPROVED,
        ]);

        // No new document should have replaced the original.
        $this->assertTrue(
            $originalDocument->fresh()->isValid()
        );
    }

    public function test_staff_chosen_expiry_is_saved_and_a_reissue_takes_a_new_one(): void
    {
        Storage::fake('supabase');

        $user = User::factory()->create(['role' => 'citizen']);

        $application = ServiceRequest::create([
            'user_id' => $user->id,
            'reference_number' => 'BRGY-20261112-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PROCESSING,
        ]);

        $issuer = app(DocumentIssuer::class);

        $this->waiveFixtureFee($application);
        $first = $issuer->issue($application, now()->addMonths(6)->endOfDay());
        $this->assertSame(now()->addMonths(6)->toDateString(), $first->fresh()->expires_at->toDateString());

        $second = $issuer->reissue($application, now()->addYear()->endOfDay());
        $this->assertSame(now()->addYear()->toDateString(), $second->fresh()->expires_at->toDateString());
        $this->assertSame(now()->addMonths(6)->toDateString(), $first->fresh()->expires_at->toDateString());
    }
}
