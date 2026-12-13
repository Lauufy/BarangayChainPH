<?php

namespace Tests\Feature;

use App\Models\BlockchainRecord;
use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\ResidentLinkRequest;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DataErasureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResidentAccountLinkingTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_approved_link_preserves_profile_walk_ins_and_document_release_rules(): void
    {
        Storage::fake('supabase');
        $staff = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create(['role' => 'citizen']);
        $resident = CitizenProfile::create(['user_id' => $account->id, 'registered_by' => $staff->id]);
        $verification = IdentityVerification::factory()->for($account)->create(['status' => IdentityVerification::VERIFIED]);
        $link = ResidentLinkRequest::create([
            'user_id' => $account->id,
            'resident_id' => $resident->id,
            'verification_id' => $verification->id,
            'status' => ResidentLinkRequest::APPROVED,
            'reviewed_by' => $staff->id,
            'reviewed_at' => now('UTC'),
        ]);
        $walkIn = $this->walkIn($resident, ['submitted_by' => $staff->id]);
        $issued = $this->walkIn($resident, ['status' => ServiceRequest::APPROVED, 'permit_number' => 'PERMIT-TEST-APPROVED']);
        $other = User::factory()->create(['role' => 'citizen']);
        $unrelated = $this->walkIn($resident, ['user_id' => $other->id]);
        $originalApplication = $walkIn->fresh()->getAttributes();
        $originalLink = $link->fresh()->getAttributes();
        $bytes = '%PDF-1.4 synthetic file';
        Storage::disk('supabase')->put('issued-documents/link.pdf', $bytes);
        $document = $issued->issuedDocuments()->create([
            'document_uuid' => (string) str()->uuid(),
            'document_number' => 'PERMIT-TEST-APPROVED',
            'version' => 1,
            'disk' => 'supabase',
            'file_path' => 'issued-documents/link.pdf',
            'file_hash' => hash('sha256', $bytes),
            'qr_code_generated_at' => now(),
            'issued_at' => now(),
        ]);
        $chain = BlockchainRecord::create([
            'issued_document_id' => $document->id,
            'network' => 'sepolia',
            'tx_hash' => '0x'.str_repeat('a', 64),
        ]);

        $this->actingAs($account)->get(route('citizen.profile'))->assertOk()->assertSee($resident->resident_number);
        $this->get(route('citizen.applications.sections.table'))->assertOk()
            ->assertSee($walkIn->reference_number)->assertDontSee($unrelated->reference_number);
        $this->get(route('citizen.dashboard.sections.recent'))->assertOk()->assertSee($walkIn->reference_number);
        $this->get(route('citizen.applications.show', $walkIn))->assertOk()->assertDontSee('Cancel Application');
        $this->post(route('citizen.applications.cancel', $walkIn), ['cancellation_reason' => 'Attempt from linked account'])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->get(route('citizen.documents.sections.table'))->assertOk()->assertSee($issued->reference_number);
        $this->post(route('citizen.applications.print', $issued))->assertStatus(423);
        $chain->update(['recorded_at' => now()]);
        $this->post(route('citizen.applications.print', $issued))->assertOk()->assertContent($bytes);
        $this->assertSame('0x'.str_repeat('a', 64), $chain->fresh()->tx_hash);
        $this->assertSame($originalApplication, $walkIn->fresh()->getAttributes());
        $this->assertSame($originalLink, $link->fresh()->getAttributes());
        $this->actingAs($other)->get(route('citizen.applications.show', $walkIn))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->post(route('citizen.applications.print', $issued))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
    }

    public function test_retired_routes_and_matching_details_cannot_claim_a_pending_resident_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create(['role' => 'citizen', 'name' => 'Matching Resident']);
        $account->citizenProfile()->create(['full_name' => $account->name, 'date_of_birth' => '1995-06-01']);
        $resident = CitizenProfile::create([
            'full_name' => $account->name,
            'date_of_birth' => '1995-06-01',
            'registered_by' => $admin->id,
        ]);
        $walkIn = $this->walkIn($resident);
        $pending = ResidentLinkRequest::create([
            'user_id' => $account->id,
            'resident_id' => $resident->id,
            'status' => ResidentLinkRequest::PENDING,
        ]);
        $attributes = $pending->fresh()->getAttributes();

        $this->actingAs($account)->get(route('citizen.profile'))->assertOk()
            ->assertDontSee('Request link')->assertDontSee($resident->resident_number);
        $this->post('/citizen/profile/resident-link', ['resident_number' => $resident->resident_number])->assertMethodNotAllowed();
        $this->get(route('citizen.applications.show', $walkIn))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertDontSee('Resident Link Requests');
        $this->get('/admin/residents/link-requests')
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->post('/admin/residents/link-requests/'.$pending->id.'/approve')->assertMethodNotAllowed();
        $this->assertSame($attributes, $pending->fresh()->getAttributes());
        $this->assertNull($resident->fresh()->user_id);
    }

    public function test_erasure_still_retains_historical_link_and_walk_in_references(): void
    {
        Storage::fake('supabase');
        $staff = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $resident = CitizenProfile::create(['user_id' => $citizen->id, 'registered_by' => $staff->id]);
        $signup = CitizenProfile::create(['full_name' => 'Archived signup']);
        $signup->forceFill(['superseded_by_profile_id' => $resident->id])->save();
        $verification = IdentityVerification::factory()->for($citizen)->create([
            'citizen_profile_id' => $signup->id,
            'status' => IdentityVerification::VERIFIED,
        ]);
        $link = ResidentLinkRequest::create([
            'user_id' => $citizen->id, 'resident_id' => $resident->id, 'verification_id' => $verification->id,
            'status' => ResidentLinkRequest::APPROVED,
        ]);
        $walkIn = $this->walkIn($resident);

        app(DataErasureService::class)->erase($citizen, $staff);

        $this->assertNull($resident->fresh()->user_id);
        $this->assertNull($signup->fresh()->full_name);
        $this->assertEquals($resident->id, $walkIn->fresh()->citizen_profile_id);
        $this->assertDatabaseHas('resident_link_requests', ['id' => $link->id, 'status' => 'approved', 'verification_id' => null]);
    }

    private function walkIn(CitizenProfile $resident, array $attributes = []): ServiceRequest
    {
        return ServiceRequest::factory()->create($attributes + [
            'user_id' => null, 'citizen_profile_id' => $resident->id, 'submission_channel' => 'walk_in',
        ]);
    }
}
