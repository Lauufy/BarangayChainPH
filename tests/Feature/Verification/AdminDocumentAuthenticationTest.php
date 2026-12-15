<?php

namespace Tests\Feature\Verification;

use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\IssuedPdfPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDocumentAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        return User::factory()->create([
            'role' => 'staff',
            'permissions' => ['documents.authenticate'],
        ]);
    }

    private function issuePermit(string $number, string $name): IssuedDocument
    {
        $citizen = User::factory()->create(['role' => 'citizen']);

        $application = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-'.Str::upper(Str::random(12)),
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => $name,
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::APPROVED,
            'permit_number' => $number,
        ]);

        return IssuedDocument::create([
            'service_request_id' => $application->id,
            'document_uuid' => (string) Str::uuid(),
            'document_number' => $number,
            'version' => 1,
            'disk' => 'local',
            'file_path' => 'issued-documents/test.pdf',
            'file_hash' => str_repeat('a', 64),
            'issued_at' => now(),
        ]);
    }

    public function test_beta_release_requires_acknowledgment_and_preserves_the_first_actor(): void
    {
        config(['app.permit_mode' => 'beta']);
        $document = $this->issuePermit(ServiceRequest::generatePermitNumber(), 'Beta Sample');
        $pdf = '%PDF-1.4 beta sample';
        Storage::fake('local')->put($document->file_path, $pdf);
        $document->update(['qr_code_generated_at' => now(), 'file_hash' => hash('sha256', $pdf)]);
        $this->confirmDocument($document, 'a');
        $operator = User::factory()->create(['role' => 'admin']);
        $url = route('admin.permits.release', $document->serviceRequest);
        $data = ['document_id' => $document->id, 'release_method' => 'resident_pickup'];
        $this->actingAs($operator)->get(route('admin.document-authentication.index', ['document' => $document->id]))
            ->assertOk()->assertDontSee('Beta testing environment')->assertDontSee('Non-official document.')->assertSee('Document type: Test record')->assertSee('Simulated release');
        config(['app.permit_mode' => 'official']);
        $print = route('admin.permits.print', $document->serviceRequest);
        $this->postJson($print, ['beta_acknowledged' => 'no'])->assertUnprocessable()->assertJsonValidationErrors('beta_acknowledged');
        $this->post($print, ['beta_acknowledged' => '1'])->assertOk()->assertContent($pdf);
        $this->assertSame(0, $document->serviceRequest->fresh()->print_count);
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('beta_acknowledged');
        $this->assertNull($document->refresh()->released_at);
        $data['beta_acknowledged'] = '1';
        $this->post($url, $data)->assertSessionHas('success', 'Simulated release recorded.');
        $this->assertNotNull($document->refresh()->released_at);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post($url, $data)->assertSessionHas('error');
        $this->assertSame($operator->id, $document->refresh()->released_by);
    }

    public function test_page_lists_an_issued_document(): void
    {
        $document = $this->issuePermit('PERMIT-AUTH-1', 'Maria Santos');

        $this->actingAs($this->staff())
            ->get(route('admin.document-authentication.sections.table'))
            ->assertOk()
            ->assertSee(route('admin.document-authentication.index', ['document' => $document->id]))
            ->assertSee(route('admin.document-authentication.show', $document))
            ->assertSee('PERMIT-AUTH-1')
            ->assertSee('Maria Santos')
            ->assertSee('Barangay Clearance')
            ->assertSee('Active');
    }

    public function test_authorized_reviewer_can_view_the_selected_version_inline(): void
    {
        $disk = Storage::fake('local');
        $document = $this->issuePermit('PERMIT-AUTH-1', 'Maria Santos');
        $pdf = '%PDF-1.4 issued version one';
        $disk->put($document->file_path, $pdf);
        $document->update(['file_hash' => hash('sha256', $pdf), 'revoked_at' => now()]);
        $url = route('admin.document-authentication.show', $document);

        $this->actingAs($this->staff())->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="PERMIT-AUTH-1-v1.pdf"')
            ->assertContent($pdf);

        $disk->put($document->file_path, 'altered');
        $this->get($url)->assertStatus(409);

        $disk->delete($document->file_path);
        $this->get($url)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
    }

    public function test_staff_without_document_permission_cannot_open_a_preview(): void
    {
        $document = $this->issuePermit('PERMIT-AUTH-1', 'Maria Santos');
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);

        $this->actingAs($staff)->get(route('admin.document-authentication.show', $document))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');

        $this->get(route('admin.document-authentication.record', $document))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->get(route('admin.document-authentication.index', ['document' => $document->id]))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
    }

    public function test_permit_shortcut_opens_its_document_record_and_preserves_release_staff_access(): void
    {
        $document = $this->issuePermit('PERMIT-AUTH-1', 'Maria Santos');
        $this->issuePermit('PERMIT-AUTH-2', 'Pedro Reyes');
        $this->confirmDocument($document, 'a');
        $permit = $document->serviceRequest;
        $recordUrl = route('admin.document-authentication.index', ['document' => $document->id]);
        $releaseUrl = route('admin.permits.release', $permit);
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.release'],
        ]);

        $this->actingAs($staff)->get(route('admin.permits.show', $permit))
            ->assertOk()
            ->assertSeeInOrder(['Certificate', 'Management', $recordUrl, 'Release Document'])
            ->assertDontSee('Physical document release')
            ->assertDontSee('action="'.route('admin.permits.print', $permit).'"', false)
            ->assertDontSee($releaseUrl);

        $this->get(route('admin.document-authentication.index'))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->get(route('admin.document-authentication.show', $document))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->get($recordUrl)
            ->assertOk()
            ->assertSeeInOrder(['Submitted By', 'View Document', $permit->reference_number, 'Physical document release', 'Release record'])
            ->assertSee('name="document_id" value="'.$document->id.'"', false)
            ->assertSee($releaseUrl)
            ->assertDontSee('Pedro Reyes')
            ->assertDontSee('alt="PERMIT-AUTH-1, page', false);

        $this->from($recordUrl)->post($releaseUrl, [
            'document_id' => $document->id,
            'release_method' => 'unavailable',
        ])->assertRedirect($recordUrl)->assertSessionHasErrors('release_method');

        $this->post($releaseUrl, [
            'document_id' => $document->id,
            'release_method' => 'authorized_representative',
        ])->assertRedirect($recordUrl)->assertSessionHas('success');

        $this->get($recordUrl)
            ->assertOk()
            ->assertSeeInOrder(['Release record', 'Authorized representative', 'Recorded by', $staff->name, 'Released at (Manila time)'])
            ->assertDontSee($releaseUrl);

        $reader = $this->staff();
        $this->actingAs($reader)->get($recordUrl.'&full=1')
            ->assertOk()
            ->assertSee('Pedro Reyes')
            ->assertSeeInOrder(['Pedro Reyes', 'View Document', 'Physical document release', 'Release record'])
            ->assertDontSee('data-record-print>', false)
            ->assertDontSee($releaseUrl);
        $this->get(route('admin.document-authentication.record', $document))->assertRedirect($recordUrl);

        $this->post($releaseUrl, [
            'document_id' => $document->id,
            'release_method' => 'resident_pickup',
        ])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
    }

    public function test_a_stale_or_mismatched_document_cannot_release_a_replacement_permit(): void
    {
        $document = $this->issuePermit('PERMIT-AUTH-1', 'Maria Santos');
        $permit = $document->serviceRequest;
        $recordUrl = route('admin.document-authentication.index', ['document' => $document->id]);
        $releaseUrl = route('admin.permits.release', $permit);
        $next = $document->replicate()->fill(['version' => 2, 'document_uuid' => (string) Str::uuid()]);
        $document->update(['revoked_at' => now()]);
        $next->save();
        $this->confirmDocument($next, 'b');
        $other = $this->issuePermit('PERMIT-AUTH-2', 'Pedro Reyes');

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get($recordUrl)
            ->assertOk()
            ->assertSee('No release was recorded for this replaced version.')
            ->assertDontSee($releaseUrl);

        $this->post($releaseUrl, ['document_id' => $document->id, 'release_method' => 'resident_pickup'])
            ->assertRedirect($recordUrl)
            ->assertSessionHas('error');
        $this->post($releaseUrl, ['document_id' => $other->id, 'release_method' => 'resident_pickup'])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');

        $this->assertNull($document->fresh()->released_at);
        $this->assertNull($next->fresh()->released_at);
        $this->assertNull($other->fresh()->released_at);
    }

    public function test_selected_record_shows_print_in_its_footer_and_checks_the_previewed_version(): void
    {
        $document = $this->issuePermit('PERMIT-AUTH-1', 'Maria Santos');
        $pdf = '%PDF-1.4 test permit';
        Storage::fake('local')->put($document->file_path, $pdf);
        $document->update(['qr_code_generated_at' => now(), 'file_hash' => hash('sha256', $pdf)]);
        $this->confirmDocument($document, 'a');
        $this->mock(IssuedPdfPreview::class)->shouldReceive('render')->once()->with($pdf)->andReturn(['aW1hZ2U=']);
        $permit = $document->serviceRequest;
        $printUrl = route('admin.permits.print', $permit);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.document-authentication.index', ['document' => $document->id, 'full' => 1]))
            ->assertOk()
            ->assertSeeInOrder(['Submitted By', 'Request ID', 'data:image/png;base64,aW1hZ2U=', 'Physical document release', 'Release record', 'data-record-print>'], false)
            ->assertSee('action="'.$printUrl.'"', false);

        $this->post($printUrl, ['document_uuid' => $document->document_uuid])
            ->assertOk()->assertContent($pdf);
        $this->post($printUrl, ['document_uuid' => (string) Str::uuid()])->assertStatus(412);
        $this->assertSame(0, $permit->fresh()->print_count);
    }

    private function confirmDocument(IssuedDocument $document, string $hashCharacter): void
    {
        $document->blockchainRecord()->create([
            'network' => 'sepolia',
            'tx_hash' => '0x'.str_repeat($hashCharacter, 64),
            'recorded_at' => now(),
        ]);
    }

    public function test_search_query_filters_document_authentication_records(): void
    {
        $this->issuePermit('PERMIT-AUTH-1', 'Maria Santos');
        $this->issuePermit('PERMIT-AUTH-2', 'Pedro Reyes');

        $this->actingAs($this->staff())
            ->get(route('admin.document-authentication.sections.table', ['search' => 'Maria Santos']))
            ->assertOk()
            ->assertSee('PERMIT-AUTH-1')
            ->assertDontSee('PERMIT-AUTH-2')
            ->assertSee('data-table-key="document-authentication"', false)
            ->assertSee('placeholder="Search by permit number or name"', false);
    }

    public function test_full_page_fallback_renders_document_records_and_keeps_pagination(): void
    {
        $staff = $this->staff();

        foreach (range(1, 11) as $number) {
            $this->issuePermit('PERMIT-AUTH-'.$number, 'Applicant '.$number);
        }

        $this->actingAs($staff)
            ->get(route('admin.document-authentication.index', ['full' => 1, 'per_page' => 10]))
            ->assertOk()
            ->assertSee('Documents Submitted')
            ->assertSee('Submitted By')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertSee('Open PDF')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.document-authentication.index', ['full' => 1, 'per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }
}
