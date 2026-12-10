<?php

namespace Tests\Feature\Citizen;

use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\IssuedPdfPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_resident_can_preview_an_approved_request(): void
    {
        $resident = User::factory()->create(['role' => 'citizen']);
        $otherResident = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->for($resident)->create(['status' => ServiceRequest::APPROVED]);
        $url = route('citizen.documents.preview', $application);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($otherResident)->get($url)->assertNotFound();
        $this->actingAs($resident)->get($url)->assertOk()
            ->assertSeeText($application->reference_number)
            ->assertSeeText('Awaiting document clearance')
            ->assertDontSee('data-download-url');

        $application->update(['status' => ServiceRequest::PENDING]);
        $this->get($url)->assertNotFound();
    }

    public function test_opening_the_current_permit_does_not_use_a_download(): void
    {
        Storage::fake('local');
        $resident = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->for($resident)->create([
            'status' => ServiceRequest::APPROVED,
            'print_limit' => 1,
        ]);
        $pdf = '%PDF-existing-issued-document';
        $permit = IssuedDocument::factory()->for($application)->create([
            'qr_code_generated_at' => now(),
            'file_hash' => hash('sha256', $pdf),
        ]);
        Storage::disk('local')->put($permit->file_path, $pdf);
        $anchor = $permit->blockchainRecord()->create(['tx_hash' => '0x'.str_repeat('a', 64)]);
        $preview = route('citizen.documents.preview', $application);
        $download = route('citizen.applications.print', $application);

        $this->actingAs($resident)->get(route('citizen.documents.sections.table'))->assertOk()
            ->assertSeeTextInOrder(['Approved', 'Status', 'Actions', 'Awaiting blockchain confirmation'])
            ->assertSee('View Document')->assertSee($preview)->assertDontSee($download);
        $this->get(route('citizen.documents', ['full' => 1]))->assertOk()
            ->assertSee('id="citizen-document-preview"', false)
            ->assertSeeText('Cancel')->assertSeeText('Download');
        $this->get($preview)->assertOk()->assertDontSee($permit->document_number)->assertDontSee($download);

        $anchor->update(['recorded_at' => now()]);
        $this->get(route('citizen.documents.sections.table'))->assertOk()
            ->assertSeeText('Blockchain confirmed')->assertDontSeeText('Awaiting blockchain confirmation');
        $this->mock(IssuedPdfPreview::class)->shouldReceive('render')->with($pdf)->twice()->andReturn(['Zmlyc3Q=', 'c2Vjb25k']);
        $this->get($preview)->assertOk()
            ->assertSeeText($permit->document_number)
            ->assertSeeText('View Request')
            ->assertSee(route('citizen.applications.show', $application))
            ->assertSee('src="data:image/png;base64,Zmlyc3Q="', false)
            ->assertSee('page 1 of 2')
            ->assertSee('src="data:image/png;base64,c2Vjb25k"', false)
            ->assertSee('page 2 of 2')
            ->assertSee($download)
            ->assertSee('data-downloads-remaining="1"', false)
            ->assertDontSee($pdf);
        $this->assertSame(0, $application->fresh()->print_count);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_preview_viewed', 'user_id' => $resident->id]);

        $this->postJson($download, ['document_uuid' => fake()->uuid()])->assertStatus(412);
        $this->assertSame(0, $application->fresh()->print_count);
        $this->postJson($download, ['document_uuid' => $permit->document_uuid])
            ->assertDownload($permit->document_number.'.pdf')
            ->assertHeader('X-Downloads-Remaining', '0')->assertContent($pdf);
        $this->postJson($download, ['document_uuid' => $permit->document_uuid])->assertForbidden();
        $this->get($preview)->assertOk()->assertSeeText($permit->document_number)
            ->assertSee('data-downloads-remaining="0"', false);
        $this->assertSame(1, $application->fresh()->print_count);

        Storage::disk('local')->put($permit->file_path, 'changed issued file');
        $this->get($preview)->assertOk()->assertSeeText('The PDF is unavailable.')
            ->assertDontSee('data:image/png')->assertDontSee($download);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_preview_blocked', 'user_id' => $resident->id]);

        IssuedDocument::factory()->for($application)->create(['version' => 2, 'qr_code_generated_at' => now()]);
        $this->get(route('citizen.documents', ['full' => 1]))->assertOk()
            ->assertSeeText('Awaiting blockchain confirmation')->assertDontSeeText('Blockchain confirmed');
        $this->get($preview)->assertOk()->assertSeeText('Awaiting document clearance')
            ->assertDontSeeText($permit->document_number)->assertDontSee($download);
    }
}
