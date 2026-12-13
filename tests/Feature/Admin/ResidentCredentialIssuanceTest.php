<?php

namespace Tests\Feature\Admin;

use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\ResidentLinkRequest;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DataErasureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResidentCredentialIssuanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_face_scan_from_registration_issues_credentials_and_opens_the_receipt_once(): void
    {
        Storage::fake('supabase');
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => [
            'users.view', 'residents.view', 'residents.add', 'residents.verify-in-person', 'residents.issue-sign-in',
        ]]);
        $registered = $this->actingAs($staff)->post(route('admin.residents.store'), [
            'user_module_return' => '1', 'full_name' => 'Registered Resident', 'date_of_birth' => '1995-04-12',
            'gender' => 'Female', 'civil_status' => 'Single', 'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo City', 'barangay' => 'San Luis', 'city_municipality' => 'Antipolo City',
            'province' => 'Rizal', 'zip_code' => '1870',
        ])->assertRedirect();
        $resident = CitizenProfile::query()->sole();
        $url = $registered->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->get($url)->assertOk()->assertSee('Verify and Issue Sign-In Details');
        $this->assertNull($resident->user_id);
        $submission = $this->photoSubmission($resident, $query['issue_on_verification']);
        $verify = route('admin.residents.verify-in-person', $resident);

        $incomplete = $submission;
        unset($incomplete['photo']);
        $this->post($verify, $incomplete)->assertRedirect($url)->assertSessionHasErrorsIn('residentPhoto', 'photo');
        $this->assertDatabaseCount('identity_verifications', 0);
        $this->assertDatabaseCount('users', 1);

        $receipt = $this->post($verify, $submission)
            ->assertOk()->assertViewIs('admin.users.index')->assertSeeText('Citizen & Roles')
            ->assertViewHas('directoryUrl', '/admin/users?users_tab=citizens')
            ->assertDontSee('id="takeResidentPhotoModal"', false)->assertSessionMissing('temporaryPassword');
        $this->assertMatchesRegularExpression('/id="residentSignInReceiptModal"[^>]*class="flex /', $receipt->getContent());
        $this->assertStringContainsString('no-store', $receipt->headers->get('Cache-Control'));
        $resident->refresh();
        $account = $resident->user;
        $this->assertTrue(Hash::check($receipt->viewData('temporaryPassword'), $account->password));
        $this->assertTrue($account->resident_password_setup_required);
        $this->assertSame('verified', $resident->identityStatus());
        $this->assertDatabaseCount('identity_verifications', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'resident.sign_in_details_issued', 'user_id' => $staff->id]);

        $this->post($verify, $submission)->assertSessionHasErrorsIn('residentPhoto', 'verification_version');
        $this->assertDatabaseCount('identity_verifications', 1);
        $this->assertDatabaseCount('users', 2);

        $retake = array_replace($this->photoSubmission($resident, $query['issue_on_verification']), ['return_page' => 'details']);
        $this->post($verify, $retake)->assertRedirect($resident->directoryUrl($staff));
        $this->assertDatabaseCount('identity_verifications', 2);
        $this->assertSame($account->password, $resident->fresh()->user->password);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_directory_view_offers_issuance_only_for_an_eligible_resident_and_authorized_staff(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => [
            'users.view', 'residents.view', 'residents.issue-sign-in',
        ]]);
        $viewer = User::factory()->create(['role' => 'staff', 'permissions' => ['users.view', 'residents.view']]);
        $resident = $this->resident($staff);
        $this->verify($resident, $staff);
        $directory = route('admin.users.index', ['users_tab' => 'citizens', 'full' => 1]);
        $key = 'resident-'.$resident->id;
        $issue = route('admin.residents.issue-sign-in', $resident);

        $this->actingAs($staff)->get($directory)->assertOk()
            ->assertDontSee('Open full resident profile')->assertSee('id="viewResidentIssueSignInBtn"', false)
            ->assertSee('id="issueResidentSignInModal"', false)
            ->assertViewHas('tableData', fn ($data) => $data['directoryRecords']->get($key)['issue_sign_in_url'] === $issue);

        $this->actingAs($viewer)->get($directory)->assertOk()
            ->assertDontSee('id="viewResidentIssueSignInBtn"', false)
            ->assertViewHas('tableData', fn ($data) => $data['directoryRecords']->get($key)['issue_sign_in_url'] === null);
        $this->post($issue)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');

        $this->actingAs($staff)->post($issue, ['verification_version' => $resident->inPersonVerificationVersion()])
            ->assertOk()->assertViewIs('admin.users.index')->assertSee('id="residentSignInReceiptModal"', false);
    }

    public function test_registration_token_cannot_issue_credentials_for_staff_with_only_verification_permission(): void
    {
        Storage::fake('supabase');
        $admin = User::factory()->create(['role' => 'admin']);
        $verifier = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'residents.verify-in-person']]);
        $resident = $this->resident($admin);
        $submission = array_replace($this->photoSubmission($resident, $resident->registrationIssuanceToken($admin)), [
            'return_page' => 'registry',
        ]);

        $this->actingAs($verifier)->post(route('admin.residents.verify-in-person', $resident), $submission)
            ->assertRedirect(route('admin.residents.index'))->assertSessionHas('success');
        $this->assertSame('verified', $resident->fresh()->identityStatus());
        $this->assertNull($resident->fresh()->user_id);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_auto_issuance_failure_rolls_back_verification_and_discards_the_new_photo(): void
    {
        Storage::fake('supabase');
        $staff = User::factory()->create(['role' => 'admin']);
        $resident = $this->resident($staff);
        $oldAccount = User::factory()->create(['role' => 'citizen']);
        ResidentLinkRequest::create([
            'user_id' => $oldAccount->id, 'resident_id' => $resident->id, 'status' => ResidentLinkRequest::APPROVED,
        ]);

        $this->actingAs($staff)->post(route('admin.residents.verify-in-person', $resident),
            $this->photoSubmission($resident, $resident->registrationIssuanceToken($staff))
        )->assertSessionHasErrorsIn('residentPhoto', 'issuance');
        $this->assertDatabaseCount('identity_verifications', 0);
        $this->assertDatabaseCount('users', 2);
        $this->assertNull($resident->fresh()->user_id);
        $this->assertSame([], Storage::disk('supabase')->allFiles());
    }

    public function test_staff_issue_credentials_once_on_the_original_verified_profile(): void
    {
        $staff = $this->issuer();
        $resident = $this->resident($staff);
        $verification = $this->verify($resident, $staff);
        $walkIn = ServiceRequest::factory()->create([
            'user_id' => null, 'citizen_profile_id' => $resident->id, 'submission_channel' => 'walk_in',
        ]);
        $original = $resident->fresh()->getAttributes();
        $originalApplication = $walkIn->fresh()->getAttributes();
        $originalVerification = $verification->fresh()->getAttributes();
        $details = $resident->directoryUrl($staff);
        $issue = route('admin.residents.issue-sign-in', $resident);
        $request = ['verification_version' => $resident->inPersonVerificationVersion()];

        $this->travel(1)->minute();
        $this->actingAs($staff)->get(route('admin.residents.index', ['view_resident' => $resident->id]))
            ->assertOk()->assertSee('Issue Sign-In Details');
        $receipt = $this->post($issue, $request)->assertOk()->assertViewIs('admin.residents.index')
            ->assertSeeText('Citizen & Roles')->assertViewHas('directoryUrl', '/admin/residents')
            ->assertSee($resident->resident_number)->assertSessionMissing('temporaryPassword');
        $secret = $receipt->viewData('temporaryPassword');
        $this->assertStringContainsString('no-store', $receipt->headers->get('Cache-Control'));
        $this->assertSame(16, strlen($secret));

        $resident->refresh();
        $account = $resident->user;
        $this->assertTrue($account->hasBarangayCredentials());
        $this->assertTrue($account->resident_password_setup_required);
        $this->assertTrue($account->isIdentityVerified());
        $this->assertSame('verified', $resident->identityStatus());
        $this->assertNull($account->email);
        $this->assertNull($account->phone);
        $this->assertNotSame($secret, $account->password);
        $this->assertTrue(Hash::check($secret, $account->password));
        $this->assertSame(array_replace($original, ['user_id' => $account->id]), $resident->getAttributes());
        $this->assertSame($originalApplication, $walkIn->fresh()->getAttributes());
        $this->assertSame($originalVerification, $verification->fresh()->getAttributes());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'resident.sign_in_details_issued',
            'user_id' => $staff->id,
            'subject_id' => (string) $resident->id,
            'outcome' => 'success',
        ]);

        $this->post($issue, $request)->assertRedirect($details)->assertSessionHas('error', 'This resident already has a linked account.');
        $this->get($details)->assertOk()->assertDontSee('Issue Sign-In Details')->assertDontSee($secret);
        $this->assertSame($account->password, $account->fresh()->password);
        $this->assertDatabaseCount('users', 2);

        $this->actingAs($account)->get(route('citizen.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_issuance_requires_permission_and_a_current_confirmed_in_person_check(): void
    {
        $staff = $this->issuer();
        $resident = $this->resident($staff);
        $issue = route('admin.residents.issue-sign-in', $resident);
        $details = $resident->directoryUrl($staff);
        $viewer = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view']]);

        $this->actingAs($viewer)->post($issue)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs($staff)->post($issue)->assertRedirect($details)->assertSessionHas('error');
        $this->verify($resident, $staff);
        $this->post($issue)->assertRedirect($details)->assertSessionHas('error');
        $version = $resident->inPersonVerificationVersion();
        $resident->update(['full_name' => 'Changed after verification']);
        $this->post($issue, ['verification_version' => $version])->assertRedirect($details)->assertSessionHas('error');
        $this->assertNull($resident->fresh()->user_id);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_historical_approved_link_prevents_reassigning_the_resident_profile(): void
    {
        $staff = $this->issuer();
        $resident = $this->resident($staff);
        $this->verify($resident, $staff);
        $oldAccount = User::factory()->create(['role' => 'citizen']);
        $link = ResidentLinkRequest::create([
            'user_id' => $oldAccount->id, 'resident_id' => $resident->id, 'status' => ResidentLinkRequest::APPROVED,
        ]);
        $original = $link->fresh()->getAttributes();

        $this->actingAs($staff)->post(route('admin.residents.issue-sign-in', $resident), [
            'verification_version' => $resident->inPersonVerificationVersion(),
        ])->assertRedirect($resident->directoryUrl($staff))->assertSessionHas('error');
        $this->assertSame($original, $link->fresh()->getAttributes());
        $this->assertNull($resident->fresh()->user_id);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_erasure_removes_profile_owned_in_person_evidence_for_an_issued_account(): void
    {
        Storage::fake('supabase');
        $staff = $this->issuer();
        $resident = $this->resident($staff);
        $verification = $this->verify($resident, $staff);
        Storage::disk('supabase')->put($verification->selfie_path, 'synthetic photo');
        $this->actingAs($staff)->post(route('admin.residents.issue-sign-in', $resident), [
            'verification_version' => $resident->inPersonVerificationVersion(),
        ])->assertOk();

        app(DataErasureService::class)->erase($resident->fresh()->user, $staff);

        Storage::disk('supabase')->assertMissing($verification->selfie_path);
        $this->assertModelMissing($verification);
        $this->assertSame($resident->resident_number, $resident->fresh()->resident_number);
    }

    private function issuer(): User
    {
        return User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'residents.issue-sign-in']]);
    }

    private function resident(User $staff): CitizenProfile
    {
        return CitizenProfile::create([
            'full_name' => 'Verified Resident',
            'date_of_birth' => '1995-04-12',
            'registered_by' => $staff->id,
        ]);
    }

    private function verify(CitizenProfile $resident, User $staff): IdentityVerification
    {
        $verification = $resident->identityVerifications()->make([
            'verification_method' => IdentityVerification::IN_PERSON,
            'status' => IdentityVerification::VERIFIED,
            'selfie_path' => 'identity-selfies/residents/'.$resident->id.'/fixture.jpg',
            'selfie_source' => 'camera',
            'consented_at' => now(),
            'submitted_at' => now(),
            'reviewed_by' => $staff->id,
            'reviewed_at' => now(),
        ]);
        $verification->approved_identity = ['name' => $resident->full_name, 'date_of_birth' => $resident->date_of_birth->toDateString()];
        $verification->save();

        return $verification;
    }

    private function photoSubmission(CitizenProfile $resident, string $token): array
    {
        return [
            'return_page' => 'users',
            'issue_on_verification' => $token,
            'verification_version' => $resident->inPersonVerificationVersion(),
            'original_id_checked' => 1,
            'name_and_birth_date_confirmed' => 1,
            'photo_consent' => 1,
            'photo' => UploadedFile::fake()->image('resident.jpg'),
        ];
    }
}
