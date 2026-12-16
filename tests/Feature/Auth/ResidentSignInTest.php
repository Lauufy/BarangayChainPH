<?php

namespace Tests\Feature\Auth;

use App\Models\BlockchainRecord;
use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResidentSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_barangay_issued_password_allows_only_setup_until_a_different_password_is_saved(): void
    {
        Http::fake(['https://api.pwnedpasswords.com/range/*' => Http::response('')]);
        $staff = User::factory()->create(['role' => 'admin']);
        $profile = CitizenProfile::create([
            'full_name' => 'Original Resident', 'date_of_birth' => '1990-04-12', 'registered_by' => $staff->id,
        ]);
        $this->verify($profile, $staff);
        $receipt = $this->actingAs($staff)->post(route('admin.residents.issue-sign-in', $profile), [
            'verification_version' => $profile->inPersonVerificationVersion(),
        ])->assertOk();
        $temporary = $receipt->viewData('temporaryPassword');
        $account = $profile->fresh()->user;
        Auth::guard('web')->logout();

        $this->get(route('resident.password.setup'))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['identifier' => strtolower($profile->resident_number), 'password' => $temporary])
            ->assertRedirect(route('resident.password.setup'))->assertSessionMissing('otp');
        $this->assertGuest();
        $this->assertNotSame($temporary, session('resident_password_setup.proof'));

        $this->useCurrentSession()->get(route('resident.password.setup'))->assertOk()->assertSeeText('Set your password');
        $this->get(route('citizen.dashboard'))->assertRedirect(route('login'));
        $this->from(route('resident.password.setup'))->put(route('resident.password.setup.store'), [
            'password' => 'PasswordNew#42', 'password_confirmation' => 'Mismatch#2026',
        ])->assertSessionHasErrors('password');
        $this->assertTrue($account->fresh()->resident_password_setup_required);

        $this->put(route('resident.password.setup.store'), [
            'password' => 'Resident#New42', 'password_confirmation' => 'Resident#New42',
        ])->assertRedirect(route('citizen.dashboard'))->assertSessionMissing('resident_password_setup')->assertSessionMissing('otp');
        $this->assertAuthenticatedAs($account);
        $this->assertFalse($account->fresh()->resident_password_setup_required);
        $this->assertFalse(Hash::check($temporary, $account->fresh()->password));
        $this->assertTrue(Hash::check('Resident#New42', $account->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.resident_password_set', 'user_id' => $account->id]);
        $this->useCurrentSession()->get(route('citizen.profile'))->assertOk()->assertSee($profile->resident_number);

        Auth::guard('web')->logout();
        $this->post(route('login.store'), ['identifier' => $profile->resident_number, 'password' => $temporary])
            ->assertSessionHasErrors('identifier');
        $this->assertGuest();
        $this->post(route('login.store'), ['identifier' => $profile->resident_number, 'password' => 'Resident#New42'])
            ->assertRedirect(route('citizen.dashboard'))->assertSessionMissing('otp');
        $this->assertAuthenticatedAs($account);
    }

    public function test_issued_account_requires_a_code_after_email_verification_even_during_password_setup(): void
    {
        Notification::fake();
        Http::fake(['https://api.pwnedpasswords.com/range/*' => Http::response('')]);
        [$account, $profile] = $this->issued(pending: true);
        $this->assertFalse($account->requiresTwoFactor());
        $account->forceFill(['email' => 'resident@example.com', 'email_verified_at' => now()])->save();
        $this->assertTrue($account->requiresTwoFactor());

        $this->post(route('login.store'), [
            'identifier' => $profile->resident_number, 'password' => 'Temporary#42',
        ])->assertRedirect(route('resident.password.setup'));
        $this->useCurrentSession()->put(route('resident.password.setup.store'), [
            'password' => 'Resident#New42', 'password_confirmation' => 'Resident#New42',
        ])->assertRedirect(route('verification.otp.show'))->assertSessionHas('otp.to', $account->email);
        $this->assertGuest();
    }

    public function test_legacy_resident_id_and_setup_revalidate_status_expiry_and_the_temporary_password(): void
    {
        Http::fake(['https://api.pwnedpasswords.com/range/*' => Http::response('')]);
        [$account, $profile] = $this->issued(pending: true, residentId: 'RES-OLDER-EXAMPLE');
        $login = ['identifier' => $profile->resident_number, 'password' => 'Temporary#42'];

        $this->post(route('login.store'), $login)->assertRedirect(route('resident.password.setup'));
        $this->useCurrentSession()->from(route('resident.password.setup'))->put(route('resident.password.setup.store'), [
            'password' => 'Temporary#42', 'password_confirmation' => 'Temporary#42',
        ])->assertSessionHasErrors(['password' => 'Choose a password different from your temporary password.']);

        $this->travel(11)->minutes();
        $this->get(route('resident.password.setup'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue($account->fresh()->resident_password_setup_required);

        $this->post(route('login.store'), $login)->assertRedirect(route('resident.password.setup'));
        $this->useCurrentSession();
        $account->update(['status' => 'suspended']);
        $this->put(route('resident.password.setup.store'), [
            'password' => 'Resident#New42', 'password_confirmation' => 'Resident#New42',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Temporary#42', $account->fresh()->password));
        $this->post(route('login.store'), $login)->assertSessionHasErrors('identifier');
        $account->update(['status' => 'inactive']);
        $this->post(route('login.store'), $login)->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_resident_id_alone_or_an_approved_profile_without_issued_credentials_cannot_sign_in(): void
    {
        [$account, $profile] = $this->issued();
        $this->post(route('login.store'), ['identifier' => $profile->resident_number, 'password' => 'wrong'])
            ->assertSessionHasErrors('identifier')->assertSessionMissing('resident_password_setup');
        $ordinary = User::factory()->create(['role' => 'citizen']);
        $ordinaryProfile = $ordinary->citizenProfile()->create(['full_name' => $account->name]);
        $this->post(route('login.store'), ['identifier' => $ordinaryProfile->resident_number, 'password' => 'password'])
            ->assertSessionHasErrors('identifier')->assertSessionMissing('resident_password_setup');
        $this->assertGuest();
    }

    public function test_existing_employee_id_with_a_resident_prefix_still_signs_in(): void
    {
        $staff = User::factory()->withoutTwoFactor()->create(['role' => 'staff']);
        $staff->employeeProfile()->create([
            'employee_id' => 'RES-STAFF-EXAMPLE', 'department' => 'Records', 'position' => 'Clerk',
        ]);

        $this->post(route('login.store'), ['identifier' => 'res-staff-example', 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_issued_resident_sees_only_eligible_original_walk_ins_and_can_save_optional_contacts(): void
    {
        Storage::fake('supabase');
        [$account, $profile, $verification] = $this->issued();
        [$other, $otherProfile, $otherVerification] = $this->issued();
        $walkIn = $this->walkIn($profile);
        $otherWalkIn = $this->walkIn($otherProfile);
        $mismatchedOwner = $this->walkIn($profile, ['user_id' => $other->id]);
        $otherChannel = $this->walkIn($profile, ['submission_channel' => 'online']);
        $issued = $this->walkIn($profile, ['status' => ServiceRequest::APPROVED, 'permit_number' => 'PERMIT-ISSUED-RESIDENT']);
        $originalWalkIn = $walkIn->fresh()->getAttributes();
        $pdf = '%PDF-1.4 issued resident fixture';
        Storage::disk('supabase')->put('issued-documents/test.pdf', $pdf);
        $document = $issued->issuedDocuments()->create([
            'document_uuid' => (string) str()->uuid(), 'document_number' => $issued->permit_number,
            'version' => 1, 'disk' => 'supabase', 'file_path' => 'issued-documents/test.pdf',
            'file_hash' => hash('sha256', $pdf), 'qr_code_generated_at' => now(), 'issued_at' => now(),
        ]);
        $chain = BlockchainRecord::create([
            'issued_document_id' => $document->id, 'network' => 'sepolia', 'tx_hash' => '0x'.str_repeat('a', 64),
        ]);

        $this->post(route('login.store'), ['identifier' => $profile->resident_number, 'password' => 'Temporary#42'])
            ->assertRedirect(route('citizen.dashboard'))->assertSessionMissing('otp');
        $this->useCurrentSession()->get(route('citizen.profile'))->assertOk()->assertSee($profile->resident_number);
        $this->get(route('citizen.dashboard.sections.recent'))->assertOk()->assertSee($walkIn->reference_number);
        $this->get(route('citizen.applications.sections.table'))->assertOk()->assertSee($walkIn->reference_number)
            ->assertDontSee($otherWalkIn->reference_number)->assertDontSee($mismatchedOwner->reference_number)
            ->assertDontSee($otherChannel->reference_number);
        $this->get(route('citizen.applications.show', $otherWalkIn))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->get(route('citizen.documents.sections.table'))->assertOk()->assertSee($issued->reference_number);
        $this->post(route('citizen.applications.print', $issued))->assertStatus(423);
        $chain->update(['recorded_at' => now()]);
        $this->post(route('citizen.applications.print', $issued))->assertOk()->assertContent($pdf);
        $this->assertSame('0x'.str_repeat('a', 64), $chain->fresh()->tx_hash);
        $this->assertSame($originalWalkIn, $walkIn->fresh()->getAttributes());

        $this->get(route('citizen.identity-verification'))->assertOk()->assertSeeText('Verified Resident')->assertSee($profile->resident_number);
        $this->get(route('citizen.identity-verification.file', ['verification' => $otherVerification, 'type' => 'selfie']))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $photo = $this->get(route('citizen.identity-verification.file', ['verification' => $verification, 'type' => 'selfie']))
            ->assertRedirect();
        $this->assertStringContainsString($verification->selfie_path, $photo->headers->get('Location'));
        $this->assertStringContainsString('no-store', $photo->headers->get('Cache-Control'));
        $this->put(route('citizen.profile.contact'), ['contact_email' => 'resident@example.test', 'contact_phone' => '09171234567'])
            ->assertRedirect(route('citizen.profile'));
        $this->assertSame('resident@example.test', $profile->fresh()->contact_email);
        $this->assertSame('+639171234567', $profile->fresh()->contact_phone);
        $this->assertNull($account->fresh()->email);
        $this->assertNull($account->fresh()->phone);
    }

    private function issued(bool $pending = false, ?string $residentId = null): array
    {
        $staff = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->withoutTwoFactor()->create([
            'name' => 'Original Resident', 'role' => 'citizen', 'email' => null, 'phone' => null,
            'password' => 'Temporary#42', 'barangay_credentials_issued_at' => now('UTC'),
            'resident_password_setup_required' => $pending,
        ]);
        $profile = $account->citizenProfile()->create([
            'full_name' => $account->name, 'resident_number' => $residentId, 'date_of_birth' => '1990-04-12',
            'registered_by' => $staff->id,
        ]);

        return [$account, $profile, $this->verify($profile, $staff)];
    }

    private function verify(CitizenProfile $profile, User $staff): IdentityVerification
    {
        $record = $profile->identityVerifications()->make([
            'verification_method' => IdentityVerification::IN_PERSON, 'status' => IdentityVerification::VERIFIED,
            'selfie_path' => 'identity-selfies/residents/'.$profile->id.'/fixture.jpg', 'selfie_source' => 'camera',
            'consented_at' => now(), 'submitted_at' => now(), 'reviewed_by' => $staff->id, 'reviewed_at' => now(),
        ]);
        $record->approved_identity = ['name' => $profile->full_name, 'date_of_birth' => $profile->date_of_birth->toDateString()];
        $record->save();

        return $record;
    }

    private function walkIn(CitizenProfile $profile, array $attributes = []): ServiceRequest
    {
        return ServiceRequest::factory()->create($attributes + [
            'user_id' => null, 'citizen_profile_id' => $profile->id, 'submission_channel' => 'walk_in',
        ]);
    }

    private function useCurrentSession(): self
    {
        return $this->withCookie(config('session.cookie'), session()->getId());
    }
}
