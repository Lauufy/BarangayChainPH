<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BlockchainRecord;
use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\ResidentLinkRequest;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\IdentityVerificationReviewed;
use App\Services\DataErasureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ResidentAccountLinkingTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_citizen_can_view_original_profile_and_eligible_walk_in_history_after_atomic_approval(): void
    {
        Storage::fake('supabase');
        $staff = $this->reviewer();
        $account = $this->citizen();
        $signup = $account->citizenProfile;
        $resident = $this->resident($staff);
        $walkIn = $this->walkIn($resident, ['submitted_by' => $staff->id]);
        $issued = $this->walkIn($resident, ['status' => ServiceRequest::APPROVED, 'permit_number' => 'PERMIT-TEST-APPROVED']);
        $unrelated = $this->walkIn($resident, ['user_id' => $this->citizen()->id]);
        $this->verify($account, $staff);
        $original = $walkIn->fresh()->getAttributes();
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

        $link = $this->requestLink($account, $resident->resident_number);
        $this->get(route('citizen.profile'))->assertOk()->assertSee('Pending staff review')->assertDontSee($resident->resident_number);
        $this->get(route('citizen.applications.show', $walkIn))->assertNotFound();
        $this->post(route('citizen.applications.print', $issued))->assertNotFound();

        // Another account already owns a walk-in on this profile. Preserve all records and block approval.
        $this->approve($staff, $link)->assertSessionHasErrors('resident_link');
        $unrelated->update(['citizen_profile_id' => $unrelated->user->citizenProfile->id]);

        $payload = $this->payload($staff, $link);
        $this->post(route('admin.residents.links.approve', $link), $payload)->assertSessionHas('success');
        $this->post(route('admin.residents.links.approve', $link), $payload)->assertSessionHas('success');

        $this->assertDatabaseHas('resident_link_requests', ['id' => $link->id, 'user_id' => $account->id, 'status' => 'approved', 'reviewed_by' => $staff->id]);
        $this->assertNotNull($link->fresh()->reviewed_at);
        $this->assertSame(0, $link->fresh()->reviewed_at->getOffset());
        $this->assertDatabaseHas('citizen_profiles', ['id' => $resident->id, 'resident_number' => $resident->resident_number, 'user_id' => $account->id]);
        $this->assertDatabaseHas('citizen_profiles', ['id' => $signup->id, 'user_id' => null, 'superseded_by_profile_id' => $resident->id]);
        $this->assertDatabaseHas('identity_verifications', ['user_id' => $account->id, 'citizen_profile_id' => $signup->id]);
        $this->assertDatabaseCount('resident_link_requests', 1);
        $this->assertSame(1, AuditLog::where('action', 'resident_link.approved')->count());
        $this->assertSame($original, $walkIn->fresh()->getAttributes());

        $this->actingAs($account->fresh())->get(route('citizen.profile'))->assertSee($resident->resident_number);
        $this->get(route('citizen.applications.sections.table'))->assertOk()->assertSee($walkIn->reference_number)->assertDontSee($unrelated->reference_number);
        $this->get(route('citizen.dashboard.sections.recent'))->assertOk()->assertSee($walkIn->reference_number);
        $this->get(route('citizen.applications.show', $walkIn))->assertOk()->assertDontSee('Cancel Application');
        $this->post(route('citizen.applications.cancel', $walkIn), ['cancellation_reason' => 'Attempt from linked account'])->assertNotFound();
        $this->get(route('citizen.documents.sections.table'))->assertOk()->assertSee($issued->reference_number);
        $this->post(route('citizen.applications.print', $issued))->assertStatus(423);
        $chain->update(['recorded_at' => now()]);
        $this->post(route('citizen.applications.print', $issued))->assertOk()->assertContent($bytes);
        $this->assertSame('0x'.str_repeat('a', 64), $chain->fresh()->tx_hash);
        $this->actingAs($this->citizen())->get(route('citizen.applications.show', $walkIn))->assertNotFound();
        $this->post(route('citizen.applications.print', $issued))->assertNotFound();
    }

    public function test_pending_requests_hide_resident_details_and_require_online_verification_and_staff_permissions(): void
    {
        $staff = $this->reviewer();
        $citizen = $this->citizen();
        $resident = $this->resident($staff);
        $walkIn = $this->walkIn($resident);

        $this->post(route('citizen.profile.resident-link'), ['resident_number' => $resident->resident_number])->assertRedirect(route('login'));
        $link = $this->requestLink($citizen, strtolower($resident->resident_number));
        $this->requestLink($citizen, 'RES-UNKNOWN');
        $this->assertDatabaseCount('resident_link_requests', 1);
        $this->get(route('citizen.profile'))->assertOk()->assertSee('Pending identity verification')->assertDontSee($resident->resident_number);
        $this->get(route('citizen.applications.sections.table'))->assertOk()->assertDontSee($walkIn->reference_number);
        $this->get(route('admin.residents.links.show', $link))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['identity.review', 'identity.approve']]))
            ->get(route('admin.residents.links.show', $link))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => ['identity.review', 'residents.view']]))
            ->get(route('admin.residents.links.index'))->assertOk()->assertSee('Pending identity verification');
        $this->get(route('admin.residents.links.show', $link))->assertOk();
        $this->post(route('admin.residents.links.approve', $link))->assertForbidden();
        $this->post(route('admin.residents.links.reject', $link), ['reason' => 'check_id'])->assertForbidden();
        $this->approve($staff, $link)->assertSessionHasErrors('resident_link');
        $this->post(route('admin.residents.links.reject', $link), ['reason' => 'identity'])->assertSessionHasErrors('resident_link');

        $unknown = $this->requestLink($this->citizen(), 'RES-UNKNOWN');
        $this->assertNull($unknown->resident_id);
        $this->get(route('citizen.profile'))->assertOk()->assertSee('Pending identity verification')->assertDontSee($resident->resident_number);
        $this->assertSame('pending', $link->fresh()->status);
    }

    public function test_mismatch_rejection_is_audited_and_keeps_history_private(): void
    {
        $staff = $this->reviewer();
        $citizen = $this->citizen();
        $this->verify($citizen, $staff);
        $resident = $this->resident($staff, ['date_of_birth' => '1994-06-01']);
        $walkIn = $this->walkIn($resident);
        $link = $this->requestLink($citizen, $resident->resident_number);

        $this->approve($staff, $link)->assertSessionHasErrors('resident_link');
        $this->post(route('admin.residents.links.reject', $link), ['reason' => 'identity'])->assertSessionHas('success');
        $this->assertDatabaseHas('resident_link_requests', ['id' => $link->id, 'reviewed_by' => $staff->id, 'status' => 'rejected', 'rejection_reason' => 'identity']);
        $this->assertDatabaseHas('audit_logs', ['subject_id' => (string) $link->id, 'user_id' => $staff->id, 'action' => 'resident_link.rejected']);

        $this->actingAs($citizen->fresh())->get(route('citizen.profile'))->assertSee(ResidentLinkRequest::REASONS['identity'])->assertDontSee($resident->resident_number);
        $this->get(route('citizen.applications.show', $walkIn))->assertNotFound();
        $this->requestLink($citizen, $resident->resident_number);
        $this->assertDatabaseCount('resident_link_requests', 2);
    }

    public function test_real_signup_records_are_preserved_and_require_staff_resolution(): void
    {
        $staff = $this->reviewer();
        $citizen = $this->citizen();
        $signup = $citizen->citizenProfile;
        $onlineApplication = ServiceRequest::factory()->create(['user_id' => $citizen->id, 'citizen_profile_id' => $signup->id]);
        $this->verify($citizen, $staff);
        $resident = $this->resident($staff);
        $link = $this->requestLink($citizen, $resident->resident_number);

        $this->approve($staff, $link)->assertSessionHasErrors('resident_link');
        $this->assertNull($resident->fresh()->user_id);
        $this->assertNull($signup->fresh()->superseded_by_profile_id);
        $this->assertSame($citizen->id, $signup->fresh()->user_id);
        $this->assertSame($signup->id, $onlineApplication->fresh()->citizen_profile_id);
        $this->assertSame('pending', $link->fresh()->status);
    }

    public function test_stale_comparisons_and_competing_claims_cannot_transfer_an_approved_profile(): void
    {
        $staff = $this->reviewer();
        $resident = $this->resident($staff);
        $one = $this->citizen();
        $two = $this->citizen();
        $this->verify($one, $staff);
        $this->verify($two, $staff);
        $first = $this->requestLink($one, $resident->resident_number);
        $second = $this->requestLink($two, $resident->resident_number);

        $stale = $this->payload($staff, $first);
        $competing = $this->payload($staff, $second);
        IdentityVerification::query()->where('user_id', $one->id)->firstOrFail()->forceFill([
            'approved_identity' => $one->latestIdentityVerification->approved_identity + ['refreshed' => true],
        ])->save();
        $this->post(route('admin.residents.links.approve', $first), $stale)->assertSessionHasErrors('resident_link');
        $this->approve($staff, $first)->assertSessionHas('success');
        $this->post(route('admin.residents.links.approve', $second), $competing)->assertSessionHasErrors('resident_link');
        $this->assertSame($one->id, $resident->fresh()->user_id);
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertSame($two->id, $two->citizenProfile->fresh()->user_id);
    }

    public function test_legacy_verification_uses_unchanged_review_details_and_erasure_scrubs_superseded_profile(): void
    {
        $this->freezeTime();
        Storage::fake('supabase');
        $staff = $this->reviewer();
        $citizen = $this->citizen();
        $signup = $citizen->citizenProfile;
        $resident = $this->resident($staff, ['resident_number' => 'RES-LEGACY-ACCOUNT']);
        $walkIn = $this->walkIn($resident);
        $this->travel(1)->minute();
        $verification = IdentityVerification::factory()->create([
            'user_id' => $citizen->id,
            'citizen_profile_id' => $signup->id,
            'status' => IdentityVerification::VERIFIED,
            'reviewed_by' => $staff->id,
            'reviewed_at' => now(),
            'document_path' => null,
        ]);
        $link = $this->requestLink($citizen, $resident->resident_number);

        $this->approve($staff, $link)->assertSessionHas('success');
        $this->assertEquals($verification->id, $link->fresh()->verification_id);
        $this->get(route('admin.residents.show', $signup))->assertNotFound();

        app(DataErasureService::class)->erase($citizen, $staff);
        $this->assertNull($resident->fresh()->user_id);
        $this->assertNull($signup->fresh()->full_name);
        $this->assertNull($signup->fresh()->date_of_birth);
        $this->assertEquals($resident->id, $walkIn->fresh()->citizen_profile_id);
        $this->assertDatabaseHas('resident_link_requests', ['id' => $link->id, 'status' => 'approved', 'verification_id' => null]);
    }

    private function reviewer(): User
    {
        return User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'identity.review', 'identity.approve', 'identity.reject']]);
    }

    private function citizen(): User
    {
        $account = User::factory()->create(['role' => 'citizen', 'name' => 'Andrea Samonte']);
        $account->citizenProfile()->create(['full_name' => $account->name, 'date_of_birth' => '1995-06-01']);

        return $account;
    }

    private function resident(User $staff, array $attributes = []): CitizenProfile
    {
        return CitizenProfile::create($attributes + ['full_name' => 'Andrea Samonte', 'date_of_birth' => '1995-06-01', 'registered_by' => $staff->id]);
    }

    private function walkIn(CitizenProfile $resident, array $attributes = []): ServiceRequest
    {
        return ServiceRequest::factory()->create($attributes + [
            'user_id' => null, 'citizen_profile_id' => $resident->id, 'submission_channel' => 'walk_in',
        ]);
    }

    private function verify(User $account, User $staff): void
    {
        Notification::fake();
        $verification = IdentityVerification::factory()->create([
            'user_id' => $account->id,
            'citizen_profile_id' => $account->citizenProfile->id,
            'document_path' => null,
        ]);

        $this->actingAs($staff)->post(route('admin.identity-verification.approve', $verification))->assertSessionHas('success');
        Notification::assertSentTo($account, IdentityVerificationReviewed::class);
        $this->assertSame('1995-06-01', $verification->fresh()->approved_identity['date_of_birth']);
    }

    private function requestLink(User $account, string $number): ResidentLinkRequest
    {
        $this->actingAs($account->fresh())->post(route('citizen.profile.resident-link'), ['resident_number' => $number])
            ->assertRedirect(route('citizen.profile'))->assertSessionHas('success');

        return ResidentLinkRequest::where('user_id', $account->id)->latest('id')->firstOrFail();
    }

    private function payload(User $staff, ResidentLinkRequest $link): array
    {
        $view = $this->actingAs($staff)->get(route('admin.residents.links.show', $link))->assertOk();

        return ['comparison' => $view->viewData('comparison')['token'], 'confirmed_match' => '1'];
    }

    private function approve(User $staff, ResidentLinkRequest $link): TestResponse
    {
        return $this->post(route('admin.residents.links.approve', $link), $this->payload($staff, $link));
    }
}
