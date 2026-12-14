<?php

namespace Tests\Feature\Verification;

use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\VerificationLog;
use App\Services\BlockchainRegistry;
use App\Services\DocumentIssuer;
use App\Services\IssuedPdfPreview;
use App\Services\PermitFields;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PermitVerificationTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Support\WithWaivedFee;

    public function test_qr_links_show_a_database_result_without_checking_the_chain(): void
    {
        $reference = (string) Str::uuid();
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');

        $this->get(route('permits.verify', $reference))
            ->assertRedirect(route('permits.verify.form', ['ref' => $reference]));

        $this->get(route('permits.verify.form', ['ref' => $reference]))
            ->assertOk()
            ->assertViewIs('permits.result')
            ->assertViewHas('status', 'invalid')
            ->assertSee('Not valid');

        $this->get(route('permits.verify.form', ['ref' => $reference, 'upload' => 1]))
            ->assertOk()
            ->assertViewIs('permits.upload')
            ->assertSee('Verify Document');

        $this->assertDatabaseCount('verification_logs', 0);
    }

    public function test_qr_scan_shows_valid_with_masked_details(): void
    {
        config(['app.permit_mode' => 'official']);
        [$document] = $this->issue();
        config(['app.permit_mode' => 'beta']);
        $this->assertMatchesRegularExpression('/^PERMIT-\d{8}-[A-Z0-9]{8}$/', $document->document_number);
        $hash = '0x'.str_repeat('a', 64);
        config(['blockchain.networks.sepolia.explorer_url' => 'https://sepolia.etherscan.io']);
        BlockchainRecord::factory()->for($document)->create([
            'network' => 'sepolia',
            'recorded_at' => now(),
            'tx_hash' => $hash,
        ]);
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');
        $redacted = base64_encode('redacted image');
        $preview = $this->mock(IssuedPdfPreview::class);
        $preview->shouldNotReceive('render');
        $preview->shouldReceive('renderRedacted')->once()
            ->withArgs(fn (IssuedDocument $permit) => $permit->is($document))
            ->andReturn($redacted);

        $this->get(route('permits.verify.form', ['ref' => $document->document_uuid]))
            ->assertOk()
            ->assertViewIs('permits.result')
            ->assertViewHas('status', 'valid')
            ->assertSee('Valid document')
            ->assertSee($document->document_number)
            ->assertSee('value="Hidden"', false)
            ->assertDontSee('Carlo')
            ->assertSee('readonly="readonly"', false)
            ->assertSeeInOrder(['Document details', 'Blockchain Viewer', 'Status lifecycle', 'Document preview'])
            ->assertSee('Sepolia Testnet')
            ->assertSee('Confirmed on blockchain')
            ->assertSee('View on Sepolia Etherscan')
            ->assertSee('0x'.str_repeat('a', 8).'…'.str_repeat('a', 8))
            ->assertSee('href="https://sepolia.etherscan.io/tx/'.$hash.'"', false)
            ->assertSee('Issued at <strong>BarangayChain PH</strong>, the official website of', false)
            ->assertSee('Upload original PDF for blockchain check')
            ->assertSee('data:image/png;base64,'.$redacted, false)
            ->assertSee('Personal details hidden');
    }

    public function test_qr_preview_hides_private_pdf_pixels_and_rejects_an_unrecognized_header(): void
    {
        config(['app.permit_mode' => 'beta']);
        try {
            $poppler = new Process([config('permit-verification.pdftoppm'), '-v'], timeout: 5);
            $poppler->run();
        } catch (RuntimeException) {
            $this->markTestSkipped('Poppler is required to test rendered previews.');
        }

        if (! $poppler->isSuccessful() || ! extension_loaded('gd')) {
            $this->markTestSkipped('Poppler and GD are required to test rendered previews.');
        }

        Storage::fake('supabase');
        $application = ServiceRequest::factory()->create([
            'applicant_name' => 'Private Holder',
            'address' => '321 Private Street',
            'purpose' => 'Private reason for issuance',
            'status' => ServiceRequest::PROCESSING,
        ]);
        $this->waiveFixtureFee($application);
        $document = app(DocumentIssuer::class)->issue($application);

        $url = route('permits.verify.form', ['ref' => $document->document_uuid]);
        config(['app.permit_mode' => 'official']);
        $response = $this->get($url)->assertOk()
            ->assertSee('Beta record found')
            ->assertSee('The QR scan checks the barangay database')
            ->assertDontSee('Verified beta document')
            ->assertSee('Personal details hidden')
            ->assertDontSee('Private Holder')
            ->assertDontSee('Private Street');
        $redacted = $response->viewData('redactedPreview');
        $image = imagecreatefromstring(base64_decode($redacted, true));
        $this->assertSame(0xF1F5F9, imagecolorat($image, intdiv(imagesx($image), 2), intdiv(imagesy($image), 2)));

        $anotherBody = Pdf::loadView('permits.san-luis', [
            'type' => $application->service_type,
            'name' => 'Different Private Holder',
            'age' => 87,
            'address' => '456 Another Private Address',
            'nationality' => 'Filipino',
            'purposeText' => 'Another private purpose',
            'details' => ['resident_since' => '1980'],
            'document' => $document,
            'issuedAt' => $document->issued_at,
            'qrCode' => '',
        ])->output();
        Storage::disk($document->disk)->put($document->file_path, $anotherBody);
        $this->get($url)->assertOk()->assertViewHas('redactedPreview', null);

        $document->update(['file_hash' => hash('sha256', $anotherBody)]);
        $this->get($url)->assertOk()->assertViewHas('redactedPreview', $redacted);

        $unrecognizedPdf = Pdf::loadHTML('<p>Private information at the top of a different layout</p>')->output();
        Storage::disk($document->disk)->put($document->file_path, $unrecognizedPdf);
        $document->update(['file_hash' => hash('sha256', $unrecognizedPdf)]);
        $this->get($url)->assertOk()->assertViewHas('redactedPreview', null)
            ->assertSee('A redacted preview is unavailable.')
            ->assertDontSee('data:image/png;base64,', false);
    }

    public function test_qr_scan_of_an_old_version_shows_revoked(): void
    {
        [$document] = $this->issue();
        $replacement = app(DocumentIssuer::class)->reissue($document->serviceRequest);

        $this->get(route('permits.verify.form', ['ref' => $document->document_uuid]))
            ->assertOk()
            ->assertViewHas('status', 'revoked')
            ->assertSee(route('permits.verify.form', ['ref' => $replacement->document_uuid]));
    }

    public function test_qr_scan_of_an_expired_permit_shows_expired(): void
    {
        [$document] = $this->issue(expired: true);

        $this->get(route('permits.verify.form', ['ref' => $document->document_uuid]))
            ->assertOk()
            ->assertViewHas('status', 'expired')
            ->assertSee('Record unavailable')
            ->assertDontSee('View on Sepolia Etherscan')
            ->assertDontSee('View transaction on explorer');
    }

    #[DataProvider('verificationReferences')]
    public function test_exact_issued_pdf_checks_the_chain_and_shows_verified_details(string $referenceType): void
    {
        config(['app.permit_mode' => 'beta']);
        [$document, $pdf] = $this->issue();
        config(['app.permit_mode' => 'official']);
        $this->mockChain($document);
        $pages = [base64_encode('page one'), base64_encode('page two')];
        $this->mock(IssuedPdfPreview::class)->shouldReceive('render')->once()->with($pdf)->andReturn($pages);

        $reference = match ($referenceType) {
            'qr' => $document->document_uuid,
            'permit' => $document->document_number,
            'legacy' => strtolower($document->serviceRequest->reference_number),
        };

        $this->upload($reference, $pdf)
            ->assertOk()
            ->assertViewIs('permits.result')
            ->assertViewHas('status', 'valid')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Verified beta document')
            ->assertSee('Not valid for official transactions.')
            ->assertSee('Ethereum Sepolia testnet record')
            ->assertSeeInOrder(['Document details', 'Blockchain Viewer', 'Status lifecycle', 'Document preview', 'data:image/png;base64,'.$pages[0], 'data:image/png;base64,'.$pages[1], 'Issued at <strong>BarangayChain PH</strong>'], false)
            ->assertViewHas('details', fn (array $details): bool => array_keys($details) === ['Document type', 'Permit number', 'Holder', 'Issued', 'Expires'])
            ->assertSee('Confirmed on blockchain')
            ->assertDontSee('Upload original PDF for blockchain check')
            ->assertDontSee('multipart/form-data', false)
            ->assertSee('Verify another permit')
            ->assertSee('href="'.route('permits.verify.form').'"', false)
            ->assertDontSee('Try another file')
            ->assertSee($document->document_number)
            ->assertSee('Carlo M***')
            ->assertDontSee('Carlo Mamaril');

        $this->assertDatabaseHas('verification_logs', [
            'service_request_id' => $document->service_request_id,
            'result' => 'valid',
        ]);
    }

    public function test_preview_failure_preserves_the_verified_result(): void
    {
        [$document, $pdf] = $this->issue();
        $this->mockChain($document);
        $this->mock(IssuedPdfPreview::class)->shouldReceive('render')->once()->with($pdf)
            ->andThrow(new RuntimeException('Preview failed'));

        $this->upload($document->document_uuid, $pdf)
            ->assertOk()
            ->assertViewHas('status', 'valid')
            ->assertSee($document->document_number)
            ->assertSee('The preview is temporarily unavailable.')
            ->assertDontSee('Preview failed');
    }

    public static function verificationReferences(): array
    {
        return [
            'QR reference' => ['qr'],
            'printed permit number' => ['permit'],
            'older printed application reference' => ['legacy'],
        ];
    }

    public function test_scan_requests_the_original_pdf_for_authentication(): void
    {
        [$document] = $this->issue();
        $this->mock(PermitFields::class)->shouldReceive('differences')->once()->andReturn([]);

        $this->post(route('permits.verify.upload'), [
            'ref' => $document->document_uuid,
            'permit' => UploadedFile::fake()->image('scan.png'),
        ])->assertOk()
            ->assertSee('Upload the original issued PDF')
            ->assertDontSee('Fake / Invalid');
    }

    public function test_edited_pdf_is_invalid_and_shows_field_differences(): void
    {
        [$document] = $this->issue();
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');
        $this->mock(PermitFields::class)->shouldReceive('differences')
            ->once()->withArgs(fn (string $path, string $mime, array $expected): bool => is_file($path)
                && $mime === 'application/pdf' && $expected['holder'] === 'Carlo Mamaril')
            ->andReturn(['Permit holder']);

        $this->upload($document->document_uuid, Pdf::loadHTML('<p>Permit holder: Another person</p>')->output())
            ->assertOk()
            ->assertViewHas('status', 'invalid')
            ->assertSee('Fields that differ')
            ->assertSee('Permit holder');
    }

    public function test_copied_qr_on_a_different_pdf_fails_even_if_extracted_fields_match(): void
    {
        [$document, $original] = $this->issue();
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');
        $this->mock(PermitFields::class)->shouldReceive('differences')->once()->andReturn([]);

        $this->upload($document->document_uuid, $original."\n% modified")
            ->assertOk()
            ->assertViewHas('status', 'invalid');
    }

    public function test_another_permits_original_pdf_cannot_verify_under_this_qr_reference(): void
    {
        [$first] = $this->issue();
        [, $otherPdf] = $this->issue('Another Holder');
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');
        $this->mock(PermitFields::class)->shouldReceive('differences')->once()->andReturn([]);

        $this->upload($first->document_uuid, $otherPdf)->assertViewHas('status', 'invalid');
    }

    public function test_another_permits_original_pdf_cannot_verify_under_an_older_printed_reference(): void
    {
        [$first] = $this->issue();
        [, $otherPdf] = $this->issue('Another Holder');
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');
        $this->mock(PermitFields::class)->shouldReceive('differences')->once()->andReturn([]);

        $this->upload($first->serviceRequest->reference_number, $otherPdf)
            ->assertViewHas('status', 'invalid');
    }

    public function test_reissued_original_is_revoked_and_links_to_its_replacement(): void
    {
        [$document, $pdf] = $this->issue();
        $replacement = app(DocumentIssuer::class)->reissue($document->serviceRequest);
        $document->refresh();
        $this->assertSame($replacement->id, $document->replaced_by);
        $this->assertSame(2, $replacement->version);
        $this->assertNotSame($document->file_hash, $replacement->file_hash);
        $this->mockChain($document);

        $this->upload($document->document_number, $pdf)
            ->assertOk()
            ->assertViewHas('status', 'revoked')
            ->assertSee('Revoked on '.$document->revoked_at->format('F j, Y'))
            ->assertSee(route('permits.verify.form', ['ref' => $replacement->document_uuid]))
            ->assertDontSee('Carlo M***');
    }

    public function test_nonexistent_permit_is_invalid_and_is_logged(): void
    {
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');

        $this->upload((string) Str::uuid(), Pdf::loadHTML('<p>Unknown permit</p>')->output())
            ->assertOk()
            ->assertViewHas('status', 'invalid');

        $this->assertDatabaseHas('verification_logs', ['service_request_id' => null, 'result' => 'invalid']);
    }

    public function test_chain_hash_mismatch_is_invalid_even_for_a_revoked_permit(): void
    {
        [$document, $pdf] = $this->issue();
        $document->update(['revoked_at' => now()]);
        $this->mockChain($document, ['fileHash' => '0x'.str_repeat('a', 64)]);

        $this->upload($document->document_uuid, $pdf)->assertViewHas('status', 'invalid');
    }

    public function test_chain_status_mismatch_is_invalid_while_revocation_is_pending(): void
    {
        [$document, $pdf] = $this->issue();
        $document->update(['revoked_at' => now()]);
        $this->mockChain($document, ['revokedAt' => 0]);

        $this->upload($document->document_uuid, $pdf)->assertViewHas('status', 'invalid');
    }

    public function test_chain_version_mismatch_is_invalid(): void
    {
        [$document, $pdf] = $this->issue();
        $this->mockChain($document, ['version' => 2]);

        $this->upload($document->document_uuid, $pdf)->assertViewHas('status', 'invalid');
    }

    public function test_node_unavailability_never_confirms_an_exact_pdf(): void
    {
        [$document, $pdf] = $this->issue();
        $this->mockChain($document, ['ok' => false]);

        $this->upload($document->document_uuid, $pdf)
            ->assertViewHas('status', 'unavailable')
            ->assertSee('Cannot verify right now');
    }

    public function test_expired_permit_is_not_valid(): void
    {
        [$document, $pdf] = $this->issue(expired: true);
        $this->mockChain($document);

        $this->upload($document->document_uuid, $pdf)
            ->assertViewHas('status', 'expired')
            ->assertDontSee('Carlo M***');
    }

    public function test_unsupported_file_is_rejected_and_logged(): void
    {
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('lookup');
        $temporaryFile = UploadedFile::fake()->createWithContent('fake.pdf', 'Plain text');

        $this->post(route('permits.verify.upload'), [
            'ref' => (string) Str::uuid(),
            'permit' => new UploadedFile($temporaryFile->getPathname(), 'fake.pdf', 'application/pdf', null, true),
        ])->assertUnprocessable()
            ->assertViewIs('permits.upload')
            ->assertSee('Choose a PDF, JPEG, or PNG file.');

        $this->assertSame('invalid', VerificationLog::sole()->result);
    }

    private function issue(string $holder = 'Carlo Mamaril', bool $expired = false): array
    {
        Storage::fake('supabase');
        view()->getFinder()->prependLocation(base_path('tests/Fixtures/verification'));
        $application = ServiceRequest::factory()->create([
            'applicant_name' => $holder,
            'status' => ServiceRequest::PROCESSING,
        ]);
        $this->waiveFixtureFee($application);
        $document = app(DocumentIssuer::class)->issue($application, $expired ? now()->subDay() : null);

        return [$document, Storage::disk('supabase')->get($document->file_path)];
    }

    private function mockChain(IssuedDocument $document, array $overrides = []): void
    {
        $anchor = BlockchainRecord::factory()->for($document)->create([
            'contract' => '0x'.str_repeat('1', 40),
            'recorded_at' => now(),
        ]);
        $this->mock(BlockchainRegistry::class)->shouldReceive('lookup')
            ->once()
            ->with($document->document_uuid, $anchor->contract, $anchor->anchorNetwork(), true)
            ->andReturn($overrides + [
                'ok' => true,
                'exists' => true,
                'fileHash' => '0x'.$document->file_hash,
                'fieldsHash' => '0x'.PermitFields::commitment($document->canonical_fields),
                'version' => $document->version,
                'revokedAt' => $document->revoked_at?->timestamp ?? 0,
            ]);
    }

    private function upload(string $reference, string $pdf): TestResponse
    {
        $temporaryFile = UploadedFile::fake()->createWithContent('permit.pdf', $pdf);

        return $this->post(route('permits.verify.upload'), [
            'ref' => $reference,
            'permit' => new UploadedFile($temporaryFile->getPathname(), 'permit.pdf', 'application/pdf', null, true),
        ]);
    }
}
