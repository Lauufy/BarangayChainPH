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
        $this->actingAs($otherResident)->get($url)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->actingAs($resident)->get($url)->assertOk()
            ->assertSeeText($application->reference_number)
            ->assertSeeText('Blockchain proof')
            ->assertSeeText('Awaiting blockchain confirmation')
            ->assertSeeText('Awaiting document clearance')
            ->assertDontSee('data-download-url');

        $application->update(['status' => ServiceRequest::PENDING]);
        $this->get($url)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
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
        $this->get($preview)->assertOk()
            ->assertSeeText('Awaiting blockchain confirmation')
            ->assertDontSeeText('Confirmed on blockchain')
            ->assertDontSee($permit->document_number)->assertDontSee($download);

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

    public function test_the_preview_and_admin_ledger_link_to_the_same_issuance_for_the_reissued_version(): void
    {
        config(['blockchain.networks.sepolia.explorer_url' => 'https://sepolia.etherscan.io']);
        $resident = User::factory()->create(['role' => 'citizen']);
        $otherResident = User::factory()->create(['role' => 'citizen']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['blockchain.view']]);
        $application = ServiceRequest::factory()->for($resident)->create(['status' => ServiceRequest::APPROVED]);
        $original = IssuedDocument::factory()->for($application)->create(['revoked_at' => now()]);
        $originalHash = '0x'.str_repeat('a', 64);
        $original->blockchainRecord()->create(['tx_hash' => $originalHash, 'recorded_at' => now()]);
        $replacement = IssuedDocument::factory()->for($application)->create(['version' => 2]);
        $issuanceHash = '0x'.str_repeat('b', 64);
        $revocationHash = '0x'.str_repeat('c', 64);
        $record = $replacement->blockchainRecord()->create(['network' => 'sepolia', 'tx_hash' => $issuanceHash]);
        $preview = route('citizen.documents.preview', $application);
        $issuanceLink = 'href="https://sepolia.etherscan.io/tx/'.$issuanceHash.'"';

        $this->actingAs($resident)->get($preview)->assertOk()
            ->assertSeeText('Awaiting blockchain confirmation')
            ->assertDontSeeText('Confirmed on blockchain')
            ->assertSee($issuanceLink, false)
            ->assertDontSee($originalHash);

        $record->update(['recorded_at' => now(), 'revoke_tx_hash' => $revocationHash]);

        $this->get($preview)->assertOk()
            ->assertSeeText($replacement->document_number)
            ->assertSeeText('Confirmed on blockchain')
            ->assertSeeText('View on Sepolia Etherscan')
            ->assertSeeText('0x'.str_repeat('b', 8).'…'.str_repeat('b', 8))
            ->assertSeeText('Check the permit’s current status separately.')
            ->assertSee($issuanceLink, false)
            ->assertDontSee($originalHash)
            ->assertDontSee($revocationHash);

        $this->actingAs($staff)->get(route('admin.blockchain-ledger.sections.table'))->assertOk()
            ->assertSeeTextInOrder([$replacement->document_number, 'v2'])
            ->assertSee($issuanceLink, false)
            ->assertSee('href="https://sepolia.etherscan.io/tx/'.$revocationHash.'"', false);

        $this->actingAs($otherResident)->get($preview)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found')
            ->assertDontSee($issuanceHash);
    }

    public function test_confirmed_issuance_without_an_explorer_link_shows_the_unavailable_message(): void
    {
        $resident = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->for($resident)->create(['status' => ServiceRequest::APPROVED]);
        $permit = IssuedDocument::factory()->for($application)->create();
        $record = $permit->blockchainRecord()->create(['network' => 'sepolia', 'recorded_at' => now()]);
        $preview = route('citizen.documents.preview', $application);

        $this->actingAs($resident)->get($preview)->assertOk()
            ->assertSeeTextInOrder(['Confirmed on blockchain', 'Network', 'Sepolia', 'Transaction link unavailable'])
            ->assertDontSeeText('Issuance transaction')
            ->assertDontSeeText('View on Sepolia Etherscan');

        config(['blockchain.networks.sepolia.explorer_url' => null]);
        $record->update(['tx_hash' => '0x'.str_repeat('b', 64)]);

        $this->get($preview)->assertOk()
            ->assertSeeTextInOrder(['Confirmed on blockchain', 'Issuance transaction', 'Transaction link unavailable'])
            ->assertDontSeeText('View on Sepolia Etherscan');
    }
}
