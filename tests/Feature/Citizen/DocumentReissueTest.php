<?php

namespace Tests\Feature\Citizen;

use App\Jobs\RecordPermitOnBlockchain;
use App\Jobs\RevokePermitOnBlockchain;
use App\Models\IdentityVerification;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BlockchainRegistry;
use App\Services\IssuedPdfPreview;
use App\Services\PermitVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentReissueTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Support\WithWaivedFee;

    public function test_eligible_citizen_can_submit_a_reissue_while_a_new_request_is_blocked(): void
    {
        Storage::fake('supabase');
        $citizen = $this->citizen('09171234567');
        $document = $this->document($citizen, 30);
        $this->actingAs($citizen)->get(route('citizen.documents.preview', $document->serviceRequest))
            ->assertOk()->assertDontSee('data-reissue-url')->assertDontSeeText('Request Reissue');
        $this->get(route('citizen.documents.sections.table'))
            ->assertOk()->assertSee('aria-label="Request Reissue"', false)
            ->assertSee(route('citizen.documents.reissue', $document))
            ->assertSee('12 Current Street')->assertSee('09171234567');
        $this->get(route('citizen.documents'))->assertOk()->assertSee('id="citizen-document-reissue"', false)
            ->assertSeeText('Supporting file (optional)')->assertSeeText('Reason for reissue');
        $this->postJson(route('citizen.certificate-of-residency.store'))->assertConflict();

        $this->withHeader('Accept', 'application/json')->post(route('citizen.documents.reissue', $document), [
            ...$this->submission(),
            'requirements' => ['reissue_support' => UploadedFile::fake()->create('support.pdf', 12, 'application/pdf')],
        ])->assertCreated()->assertJsonPath('url', route('citizen.applications'));

        $reissue = ServiceRequest::where('request_type', ServiceRequest::TYPE_REISSUE)->sole();
        $this->assertSame($document->id, $reissue->original_issued_document_id);
        $this->assertSame($citizen->id, $reissue->user_id);
        $this->assertSame(ServiceRequest::PENDING, $reissue->status);
        $this->assertSame('+639181234567', $reissue->contact_number);
        $this->assertSame('34 Updated Street', $reissue->address);
        $this->assertSame('Professional registration', $reissue->purpose);
        $this->assertSame('My registration is being renewed.', $reissue->details['reissue_reason']);
        $this->assertNotNull($reissue->ticket);
        Storage::disk('supabase')->assertExists($reissue->documents()->sole()->path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_reissue_requested', 'user_id' => $citizen->id]);
        $this->assertNull($document->fresh()->revoked_at);
        $this->get(route('citizen.applications.sections.table'))->assertOk()
            ->assertSee($reissue->reference_number)->assertDontSee($document->serviceRequest->reference_number)
            ->assertDontSee('aria-label="Sort by date"', false)->assertDontSee('aria-label="Table views"', false);
    }

    public function test_a_type_can_override_the_window_and_submissions_before_it_are_rejected(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 12)->setTime(23, 55));
        config(['barangay_services.services.certificate-of-residency.reissue_window_days' => 10]);
        $citizen = $this->citizen();
        $document = $this->document($citizen, 11);
        $message = 'Reissue available starting December 13, 2026.';

        $this->actingAs($citizen)->get(route('citizen.documents.preview', $document->serviceRequest))
            ->assertOk()->assertSeeText($message)->assertDontSee('data-reissue-url');
        $this->postJson(route('citizen.documents.reissue', $document), $this->submission())
            ->assertConflict()->assertJsonPath('message', $message);
        $this->assertDatabaseCount('service_requests', 1);
        $this->travel(5)->minutes();
        $this->postJson(route('citizen.documents.reissue', $document), $this->submission())->assertCreated();
    }

    public function test_duplicate_reissue_is_rejected_and_its_status_is_visible(): void
    {
        $citizen = $this->citizen();
        $document = $this->document($citizen, 20);
        $url = route('citizen.documents.reissue', $document);
        $this->actingAs($citizen)->postJson($url, $this->submission())->assertCreated();
        $this->postJson($url, $this->submission())
            ->assertConflict()->assertJsonPath('message', 'Reissue in progress. Status: Pending.');
        $this->get(route('citizen.documents.preview', $document->serviceRequest))
            ->assertOk()->assertSeeText('Reissue in progress. Status: Pending.')->assertDontSee('data-reissue-url');
        $this->assertDatabaseCount('service_requests', 2);
        $this->assertDatabaseCount('tickets', 1);
    }

    public function test_another_citizen_cannot_request_reissue_of_the_document(): void
    {
        $document = $this->document($this->citizen(), 10);
        $this->actingAs($this->citizen())->postJson(route('citizen.documents.reissue', $document), $this->submission())
            ->assertNotFound();
        $this->assertDatabaseCount('service_requests', 1);
    }

    public function test_a_disabled_type_is_hidden_and_form_errors_are_returned_for_an_eligible_type(): void
    {
        $citizen = $this->citizen();
        $document = $this->document($citizen, 10);
        config(['barangay_services.services.certificate-of-residency.allow_reissue' => false]);
        $this->actingAs($citizen)->get(route('citizen.documents.preview', $document->serviceRequest))
            ->assertOk()->assertDontSeeText('Request Reissue');
        $url = route('citizen.documents.reissue', $document);
        $this->postJson($url, $this->submission())->assertConflict();
        config(['barangay_services.services.certificate-of-residency.allow_reissue' => true]);
        $this->postJson($url, ['purpose' => 'Other', 'contact_number' => '900'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contact_number', 'address', 'other_purpose', 'reissue_reason', 'agree_truth']);
        $this->assertDatabaseCount('service_requests', 1);
    }

    public function test_the_original_is_replaced_only_when_the_new_document_is_confirmed(): void
    {
        config(['app.permit_mode' => 'beta']);
        Storage::fake('supabase');
        Bus::fake([RecordPermitOnBlockchain::class, RevokePermitOnBlockchain::class]);
        $citizen = $this->citizen();
        $original = $this->document($citizen, 10);
        $originalPdf = '%PDF-original-permit';
        $original->update(['file_hash' => hash('sha256', $originalPdf)]);
        $this->actingAs($citizen)->postJson(route('citizen.documents.reissue', $original), $this->submission())->assertCreated();
        $reissue = ServiceRequest::where('request_type', ServiceRequest::TYPE_REISSUE)->sole();
        $admin = User::factory()->create(['role' => 'admin']);

        $registry = $this->mock(BlockchainRegistry::class);
        $registry->shouldReceive('contractInfo')->once()->andReturn(null);
        $registry->shouldReceive('lookup')->with($original->document_uuid, '0xcontract', 'sepolia', false)
            ->twice()->andReturn(['ok' => true, 'exists' => true, 'fileHash' => '0x'.$original->file_hash, 'revokedAt' => 0]);
        $registry->shouldReceive('lookup')->twice()->andReturn(['ok' => true, 'exists' => false]);
        $registry->shouldReceive('issueVersioned')->twice()->andReturn(
            ['ok' => false, 'error' => 'ContractPaused'],
            ['ok' => true, 'txHash' => '0xreplacement', 'contract' => '0xcontract']
        );
        $this->mock(IssuedPdfPreview::class)->shouldReceive('renderRedacted')->andReturn(null);

        $this->actingAs($admin)->get(route('admin.permits.show', $reissue))->assertOk()
            ->assertSeeText('Reissue')->assertSeeText($original->document_number);
        $this->post(route('admin.permits.start-review', $reissue))->assertRedirect();
        $this->waiveFixtureFee($reissue);
        $this->post(route('admin.permits.approve', $reissue), ['expires_at' => now()->addYear()->toDateString()])
            ->assertRedirect()->assertSessionHas('success');
        $new = $reissue->issuedDocuments()->sole();
        Bus::assertDispatched(RecordPermitOnBlockchain::class);

        $job = new RecordPermitOnBlockchain($new->id);
        $job->handle($registry);
        $this->assertNull($original->fresh()->revoked_at);
        $this->assertNull($new->fresh()->blockchainRecord->recorded_at);
        $this->get(route('permits.verify.form', ['ref' => $original->document_uuid]))
            ->assertViewHas('status', 'valid')
            ->assertSeeText('Beta record found');
        $this->get(route('permits.verify.form', ['ref' => $new->document_uuid]))->assertSeeText('Cannot verify right now');
        $verification = app(PermitVerification::class);
        $upload = UploadedFile::fake()->createWithContent('original.pdf', $originalPdf);
        $this->assertSame('valid', $verification->check($original->document_uuid, $upload)['status']);
        Bus::assertNotDispatched(RevokePermitOnBlockchain::class);

        $job->handle($registry);
        $this->assertSame($new->id, $original->fresh()->replaced_by);
        $this->assertNotNull($original->fresh()->revoked_at);
        $this->assertSame('0xreplacement', $new->fresh()->blockchainRecord->tx_hash);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_replaced', 'user_id' => $admin->id]);
        Bus::assertDispatched(RevokePermitOnBlockchain::class, fn ($job) => $job->issuedDocumentId === $original->id);
        $this->assertSame('revoked', $verification->check($original->document_uuid, $upload)['status']);
        $this->get(route('permits.verify.form', ['ref' => $original->document_uuid]))->assertSeeText($new->document_number);
        $this->actingAs($citizen)->get(route('citizen.documents.sections.table'))->assertSeeText('Replaced');
    }

    private function citizen(?string $phone = null): User
    {
        $citizen = User::factory()->create(['role' => 'citizen', 'phone' => $phone]);
        $citizen->citizenProfile()->create([
            'date_of_birth' => '1990-01-01', 'address' => '12 Current Street', 'barangay' => 'San Luis',
            'civil_status' => 'Single', 'nationality' => 'Filipino', 'gender' => 'Female', 'place_of_birth' => 'San Luis',
            'city_municipality' => 'Antipolo City', 'province' => 'Rizal', 'zip_code' => '1870',
        ]);
        IdentityVerification::factory()->for($citizen)->create(['status' => IdentityVerification::VERIFIED]);

        return $citizen;
    }

    private function document(User $citizen, int $daysToExpiry): IssuedDocument
    {
        $application = ServiceRequest::factory()->for($citizen)->create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_RESIDENCY,
            'status' => ServiceRequest::APPROVED,
            'permit_number' => ServiceRequest::generatePermitNumber(),
        ]);
        $document = IssuedDocument::factory()->for($application)->create([
            'document_number' => $application->permit_number,
            'expires_at' => now('Asia/Manila')->addDays($daysToExpiry)->endOfDay(),
        ]);
        $document->blockchainRecord()->create(['recorded_at' => now(), 'tx_hash' => '0xoriginal', 'contract' => '0xcontract']);

        return $document;
    }

    private function submission(): array
    {
        return [
            'contact_number' => '09181234567', 'address' => '34 Updated Street',
            'purpose' => 'Other', 'other_purpose' => 'Professional registration',
            'reissue_reason' => 'My registration is being renewed.', 'agree_truth' => '1',
        ];
    }
}
