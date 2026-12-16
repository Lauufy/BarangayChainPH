<?php

namespace Tests\Feature\Admin;

use App\Jobs\RecordPermitOnBlockchain;
use App\Models\BlockchainRecord;
use App\Models\CitizenProfile;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BlockchainRegistry;
use App\Services\DocumentIssuer;
use App\Services\PermitApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WalkInApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_completing_missing_profile_details_from_permits_uses_the_directory_modal_and_returns_to_services(): void
    {
        $staff = User::factory()->create(['role' => 'admin']);
        $resident = CitizenProfile::create([
            'full_name' => 'Incomplete Resident', 'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis', 'registered_by' => $staff->id,
        ]);
        $services = route('admin.permits.walk-in.manual');
        $editor = $resident->directoryUrl($staff, ['edit_resident' => $resident->id, 'return_to_walk_in' => 1]);

        $this->actingAs($staff)->get($services)->assertOk()
            ->assertSee('Choose Barangay Service')
            ->assertSee('Change applicant')
            ->assertSee(route('admin.permits.index').'#new-walk-in')
            ->assertDontSee($resident->resident_number);
        $this->get($editor)->assertOk()->assertSee('id="editResidentDetailsModal"', false)
            ->assertSee('name="return_to_walk_in" value="1"', false);
        $this->from($editor)->patch(route('admin.residents.update', $resident), [
            'full_name' => $resident->full_name, 'date_of_birth' => '1990-04-12', 'barangay' => 'San Luis',
            'gender' => 'Female', 'civil_status' => 'Single', 'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo City', 'city_municipality' => 'Antipolo City',
            'province' => 'Rizal', 'zip_code' => '1870', 'return_to_walk_in' => 1,
        ])->assertRedirect($services);
        $this->assertTrue($resident->fresh()->hasCompleteDetails());
    }

    public function test_walk_in_intake_offers_account_choice_and_keeps_profile_registration_separate(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in', 'users.view', 'residents.view', 'residents.add', 'residents.verify-in-person', 'residents.issue-sign-in'],
        ]);
        $entryUrl = route('admin.users.index', ['create' => 'resident', 'walk_in' => 1]);
        $pickerUrl = route('admin.permits.index').'#new-walk-in';
        $servicesUrl = route('admin.permits.walk-in.manual');
        $residentRegistrationUrl = route('admin.residents.register-with-id');

        $this->actingAs($staff)->get(route('admin.permits.index'))
            ->assertOk()
            ->assertSee($pickerUrl)
            ->assertSee('id="walk-in-modal"', false)
            ->assertSee('Search by name and select the applicant')
            ->assertDontSee('Loading citizen accounts')
            ->assertDontSee('data-spinner hidden', false)
            ->assertSee('Does the applicant have an existing account?')
            ->assertSee($servicesUrl)
            ->assertDontSee($residentRegistrationUrl)
            ->assertDontSee($entryUrl);

        $this->get(route('admin.permits.walk-in'))->assertRedirect($pickerUrl);
        $this->get($pickerUrl)
            ->assertOk()
            ->assertSee('Does the applicant have an existing account?')
            ->assertSee(route('admin.permits.walk-in.registered'))
            ->assertSee($servicesUrl);
        $this->get($servicesUrl)
            ->assertOk()
            ->assertSee('Choose Barangay Service')
            ->assertSee(route('admin.permits.walk-in.create', 'barangay-clearance'));

        $this->get($entryUrl)
            ->assertOk()
            ->assertViewHasAll(['createAsResident' => true, 'walkInRegistration' => true])
            ->assertSee('id="createUserModal"', false)
            ->assertSee('class="flex fixed inset-0', false)
            ->assertSee('<option value="citizen" selected>', false)
            ->assertSee('name="walk_in_return" value="1"', false)
            ->assertSee($pickerUrl)
            ->assertSee('Select existing resident');

        $payload = [
            'role' => 'citizen',
            'user_module_return' => '1',
            'walk_in_return' => '1',
            'full_name' => 'Walk-in Sample Resident',
            'date_of_birth' => '1990-04-12',
            'gender' => 'Female',
            'civil_status' => 'Single',
            'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo City',
            'barangay' => 'San Luis',
            'city_municipality' => 'Antipolo City',
            'province' => 'Rizal',
            'zip_code' => '1870',
        ];
        $invalid = $payload;
        unset($invalid['gender']);

        $validation = $this->from($entryUrl)->post(route('admin.residents.store'), $invalid)
            ->assertRedirect($entryUrl)
            ->assertSessionHasErrors('gender')
            ->assertSessionHasInput('full_name', $payload['full_name']);
        $this->assertDatabaseCount('citizen_profiles', 0);

        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $validation->getCookie($sessionCookie)->getValue())->get($entryUrl)
            ->assertOk()
            ->assertViewHas('createFailed', true)
            ->assertSee('value="Walk-in Sample Resident"', false)
            ->assertSee('name="walk_in_return" value="1"', false);

        $response = $this->from($entryUrl)->post(route('admin.residents.store'), $payload);

        $resident = CitizenProfile::query()->sole();
        $response->assertRedirect($servicesUrl);
        $this->assertSame($staff->id, $resident->registered_by);
        $this->get($servicesUrl)->assertOk()->assertSee('Choose Barangay Service')->assertSee('Start application');
    }

    public function test_walk_in_registration_uses_the_current_permissions(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in', 'users.view', 'users.add'],
        ]);
        $entryUrl = route('admin.users.index', ['create' => 'resident', 'walk_in' => 1]);
        $pickerUrl = route('admin.permits.index').'#new-walk-in';

        $this->actingAs($staff)->get($pickerUrl)
            ->assertOk()
            ->assertDontSee('Register Resident')
            ->assertDontSee($entryUrl);

        $this->get($entryUrl)
            ->assertOk()
            ->assertViewHasAll(['createAsResident' => false, 'walkInRegistration' => false])
            ->assertDontSee('name="walk_in_return"', false);

        $registrar = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in', 'residents.view', 'residents.add'],
        ]);

        $this->actingAs($registrar)->get($pickerUrl)
            ->assertOk()
            ->assertDontSee($entryUrl)
            ->assertSee(route('admin.permits.walk-in.manual'))
            ->assertDontSee(route('admin.permits.walk-in.registered'));
    }

    public function test_walk_in_picker_shows_services_without_requiring_a_resident_or_resident_permission(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);

        $url = route('admin.permits.index').'#new-walk-in';
        $servicesUrl = route('admin.permits.walk-in.manual');
        $this->actingAs($staff)->get($url)
            ->assertOk()
            ->assertSee('Does the applicant have an existing account?')
            ->assertSee($servicesUrl);
        $this->get($servicesUrl)
            ->assertOk()
            ->assertSee('Choose Barangay Service')
            ->assertSee('Barangay Clearance')
            ->assertSee('Certificate of Indigency')
            ->assertSee(route('admin.permits.walk-in.create', 'certificate-of-indigency'))
            ->assertDontSee('Select resident')
            ->assertDontSee('name="search"', false);

        $this->assertDatabaseCount('citizen_profiles', 0);
    }

    public function test_walk_in_account_lookup_shows_active_citizens_and_filters_by_name_only(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in', 'users.view'],
        ]);
        $account = User::factory()->create([
            'role' => 'citizen',
            'name' => 'Maria Santos',
            'email' => 'maria@example.test',
            'email_verified_at' => now(),
        ]);
        $resident = $account->citizenProfile()->create([
            'full_name' => 'Maria Santos',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);
        $unverifiedAccount = User::factory()->unverified()->create([
            'role' => 'citizen',
            'name' => 'Maria Other',
            'email' => 'unverified@example.test',
        ]);
        $unverifiedResident = $unverifiedAccount->citizenProfile()->create([
            'full_name' => 'Maria Other',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);
        $inactiveAccount = User::factory()->create([
            'role' => 'citizen',
            'name' => 'Maria Santos',
            'email' => 'inactive@example.test',
            'email_verified_at' => now(),
            'status' => 'inactive',
        ]);
        $inactiveResident = $inactiveAccount->citizenProfile()->create([
            'full_name' => 'Maria Inactive',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);
        $lookup = route('admin.permits.walk-in.registered.search');

        $this->actingAs($staff)->get(route('admin.permits.walk-in.registered'))
            ->assertOk()
            ->assertSee('Current citizen accounts')
            ->assertSee('name="full_name"', false)
            ->assertDontSee('name="date_of_birth"', false)
            ->assertDontSee('contact_email')
            ->assertSee('Maria Santos')
            ->assertSee('Maria Other')
            ->assertDontSee('Maria Inactive')
            ->assertDontSee($resident->resident_number);

        $headers = ['X-Walk-In' => 'directory', 'Accept' => 'application/json'];
        $this->get(route('admin.permits.walk-in.registered'), $headers)
            ->assertOk()
            ->assertViewIs('admin.permits.walk-in.directory')
            ->assertSee('Current citizen accounts')
            ->assertDontSee('Applicant has no account')
            ->assertSee('data-user-cell', false)
            ->assertSee('maria@example.test')
            ->assertSee('Select account')
            ->assertSee(route('admin.permits.walk-in.registered.services', $resident))
            ->assertDontSee('Find Existing Citizen Account');

        $this->post($lookup, ['full_name' => 'Santos'], $headers)
            ->assertOk()
            ->assertViewIs('admin.permits.walk-in.directory')
            ->assertSee('Maria Santos')
            ->assertDontSee('Maria Other')
            ->assertSee('data-accounts')
            ->assertSee('data-all=')
            ->assertDontSee('type="submit"', false);

        $this->post($lookup, ['full_name' => 'maria'])
            ->assertOk()
            ->assertViewHas('matches', fn ($matches) => $matches->contains('id', $resident->id)
                && $matches->contains('id', $unverifiedResident->id))
            ->assertSee('Maria Santos')
            ->assertSee('Maria Other')
            ->assertDontSee('Maria Inactive')
            ->assertDontSee('Date of birth')
            ->assertDontSee($resident->resident_number);

        $this->get(route('admin.permits.walk-in.registered.services', $resident))
            ->assertOk()
            ->assertSee(route('admin.permits.index').'#new-walk-in')
            ->assertSee(route('admin.permits.walk-in.registered.create', [$resident, 'certificate-of-indigency']));

        $this->post($lookup, ['full_name' => 'Unrecognized Person'])
            ->assertOk()
            ->assertViewHas('matches', fn ($matches) => $matches->isEmpty())
            ->assertSee('No active citizen account matched that name');

        $limitedStaff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $this->actingAs($limitedStaff)->get(route('admin.permits.index').'#new-walk-in')
            ->assertOk()->assertDontSee(route('admin.permits.walk-in.registered'));
        $this->get(route('admin.permits.walk-in.registered'))
            ->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');
    }

    public function test_registered_walk_in_requires_account_confirmation_and_links_the_application(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in', 'users.view'],
        ]);
        $account = User::factory()->create([
            'role' => 'citizen',
            'name' => 'Maria Santos',
            'email' => 'maria@example.test',
            'email_verified_at' => now(),
        ]);
        $resident = $account->citizenProfile()->create([
            'full_name' => 'Maria Santos',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);
        $form = route('admin.permits.walk-in.registered.create', [$resident, 'certificate-of-indigency']);
        $url = route('admin.permits.walk-in.registered.store', [$resident, 'certificate-of-indigency']);
        $payload = [
            'profile_name' => 'Maria Santos',
            'profile_date_of_birth' => '1990-04-12',
            'profile_civil_status' => 'Single',
            'profile_nationality' => 'Filipino',
            'profile_phone' => '',
            'profile_address' => 'Antipolo City, Rizal',
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'submission_token' => (string) str()->uuid(),
            'verification_method' => 'original_id_seen',
            'consent_method' => 'verbal',
            'applicant_confirmed' => '1',
            'expires_at' => '2027-12-14',
        ];

        $this->actingAs($staff)->get($form)->assertOk()
            ->assertSee('name="account_match_confirmed"', false)
            ->assertSee('Maria Santos');
        $this->from($form)->post($url, $payload)
            ->assertRedirect($form)->assertSessionHasErrors('account_match_confirmed');
        $this->assertDatabaseCount('service_requests', 0);

        $payload['account_match_confirmed'] = '1';
        $this->fakeDirectWalkInIssuance();
        $response = $this->post($url, $payload);
        $application = ServiceRequest::query()->sole();

        $response->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success');
        $this->assertSame($account->id, $application->user_id);
        $this->assertSame($resident->id, $application->citizen_profile_id);
        $this->assertSame('Maria Santos', $application->applicant_name);
        $this->assertSame(ServiceRequest::APPROVED, $application->status);
        $this->assertDatabaseCount('citizen_profiles', 1);
        $this->assertDatabaseCount('issued_documents', 1);
    }

    public function test_walk_in_form_returns_to_the_service_picker_for_admin_and_staff(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $actor = User::factory()->create([
                'role' => $role,
                'permissions' => ['permits.review', 'permits.walk-in'],
            ]);
            $services = route('admin.permits.walk-in.manual');
            $form = route('admin.permits.walk-in.create', 'certificate-of-indigency');

            $this->actingAs($actor)->get($form)->assertOk()
                ->assertSee('id="back-button" href="'.$services.'"', false)
                ->assertSee('name="profile_name"', false)
                ->assertSee('name="profile_date_of_birth"', false)
                ->assertSee('name="submission_token"', false)
                ->assertSee('name="expires_at"', false)
                ->assertSee('3 months')
                ->assertSee('6 months')
                ->assertSee('1 year')
                ->assertDontSee('<dialog id="application-privacy-consent-dialog"', false)
                ->assertSee('>Back</a>', false)
                ->assertSee('without creating a resident profile or online account')
                ->assertDontSee(route('citizen.services'));
            $this->get($services)->assertOk()->assertSee('Choose Barangay Service');
        }
    }

    public function test_walk_in_identity_method_precedes_optional_documents_and_barangay_check_needs_no_id_upload(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $form = route('admin.permits.walk-in.create', 'barangay-clearance');

        $this->actingAs($staff)->get($form)->assertOk()
            ->assertSeeInOrder([
                'Identity verification method',
                'Supporting documents',
                'Valid government ID (optional)',
            ]);

        $this->fakeDirectWalkInIssuance();
        $response = $this->post(route('admin.permits.walk-in.store', 'barangay-clearance'), [
            'profile_name' => 'Walk-in Applicant',
            'profile_date_of_birth' => '1990-04-12',
            'profile_civil_status' => 'Single',
            'profile_nationality' => 'Filipino',
            'profile_phone' => '9171234567',
            'profile_address' => 'Antipolo City, Rizal',
            'purpose' => 'Employment',
            'contact_number' => '9171234567',
            'resident_since' => '2010',
            'id_presented' => 'SSS',
            'agree_truth' => '1',
            'submission_token' => (string) str()->uuid(),
            'verification_method' => 'barangay_record_checked',
            'consent_method' => 'verbal',
            'applicant_confirmed' => '1',
            'expires_at' => '2027-12-14',
        ]);

        $application = ServiceRequest::query()->sole();
        $response->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success');
        $this->assertSame('barangay_record_checked', $application->verification_method);
        $this->assertCount(0, $application->documents);
    }

    public function test_authorized_staff_can_submit_an_accountless_walk_in_and_issue_it_directly(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $this->fakeDirectWalkInIssuance();
        $payload = [
            'profile_name' => 'Walk-in Applicant',
            'profile_date_of_birth' => '1990-04-12',
            'profile_civil_status' => 'Single',
            'profile_nationality' => 'Filipino',
            'profile_phone' => '9171234567',
            'profile_address' => 'Antipolo City, Rizal',
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'submission_token' => (string) str()->uuid(),
            'verification_method' => 'original_id_seen',
            'consent_method' => 'verbal',
            'applicant_confirmed' => '1',
            'expires_at' => '2027-12-14',
        ];
        $response = $this->actingAs($staff)->post(route('admin.permits.walk-in.store', 'certificate-of-indigency'), $payload);

        $application = ServiceRequest::query()->firstOrFail();
        $response->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success', 'The official walk-in permit was issued. Print it from this record after blockchain confirmation.');
        $this->assertNull($application->user_id);
        $this->assertNull($application->citizen_profile_id);
        $this->assertSame('Walk-in Applicant', $application->applicant_name);
        $this->assertSame(36, $application->age);
        $this->assertSame('Single', $application->civil_status);
        $this->assertSame('Antipolo City, Rizal', $application->address);
        $this->assertSame('+639171234567', $application->contact_number);
        $this->assertSame('Filipino', $application->details['nationality']);
        $this->assertSame('walk_in', $application->submission_channel);
        $this->assertSame($staff->id, $application->submitted_by);
        $this->assertSame('original_id_seen', $application->verification_method);
        $this->assertSame($staff->id, $application->identity_checked_by);
        $this->assertNotNull($application->identity_checked_at);
        $this->assertSame('verbal', $application->consent_method);
        $this->assertSame($staff->id, $application->consent_confirmed_by);
        $this->assertSame(ServiceRequest::APPROVED, $application->status);
        $this->assertSame($staff->id, $application->processed_by);
        $this->assertNotNull($application->processed_at);
        $this->assertNotNull($application->approved_at);
        $this->assertDatabaseCount('tickets', 0);

        $document = $application->issuedDocuments()->sole();
        $this->assertSame('2027-12-14', $document->expires_at->toDateString());
        $this->assertTrue(Storage::disk('supabase')->exists($document->file_path));
        $this->assertDatabaseHas('blockchain_records', ['issued_document_id' => $document->id]);
        Queue::assertPushedTimes(RecordPermitOnBlockchain::class, 1);
        $this->actingAs($staff)->get(route('admin.permits.walk-in.acknowledgment', $application))
            ->assertRedirect(route('admin.permits.show', $application));
    }

    public function test_walk_in_submission_requires_applicant_confirmation_and_is_idempotent(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $form = route('admin.permits.walk-in.create', 'certificate-of-indigency');
        $services = route('admin.permits.walk-in.manual');
        $url = route('admin.permits.walk-in.store', 'certificate-of-indigency');
        $payload = [
            'profile_name' => 'Walk-in Applicant',
            'profile_date_of_birth' => '1990-04-12',
            'profile_civil_status' => 'Single',
            'profile_nationality' => 'Filipino',
            'profile_address' => 'Antipolo City, Rizal',
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'submission_token' => (string) str()->uuid(),
            'verification_method' => 'original_id_seen',
            'consent_method' => 'written',
            'expires_at' => '2027-12-14',
        ];

        $this->actingAs($staff)->from(route('citizen.services'))
            ->post($url, $payload)
            ->assertRedirect($form)
            ->assertSessionHasErrors('applicant_confirmed')
            ->assertSessionHasInput('purpose', 'Scholarship');
        $this->get($form)->assertOk()
            ->assertSee('id="back-button" href="'.$services.'"', false)
            ->assertDontSee(route('citizen.services'));
        $this->assertDatabaseCount('service_requests', 0);

        $payload['applicant_confirmed'] = '1';
        $this->fakeDirectWalkInIssuance();
        $created = $this->actingAs($staff)->post($url, $payload);
        $application = ServiceRequest::query()->firstOrFail();
        $created->assertRedirect(route('admin.permits.show', $application));

        $this->post($url, $payload)
            ->assertRedirect(route('admin.permits.show', $application));
        $this->assertDatabaseCount('service_requests', 1);
        $this->assertDatabaseCount('citizen_profiles', 0);
        $this->assertDatabaseCount('issued_documents', 1);
        Queue::assertPushedTimes(RecordPermitOnBlockchain::class, 1);
    }

    public function test_failed_direct_issuance_does_not_report_success_or_create_an_issued_document(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $this->mock(PermitApprovalService::class)
            ->shouldReceive('issue')
            ->once()
            ->andThrow(new \RuntimeException('PDF storage unavailable.'));

        $form = route('admin.permits.walk-in.create', 'certificate-of-indigency');
        $response = $this->actingAs($staff)->post(route('admin.permits.walk-in.store', 'certificate-of-indigency'), [
            'profile_name' => 'Walk-in Applicant',
            'profile_date_of_birth' => '1990-04-12',
            'profile_civil_status' => 'Single',
            'profile_nationality' => 'Filipino',
            'profile_address' => 'Antipolo City, Rizal',
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'submission_token' => (string) str()->uuid(),
            'verification_method' => 'original_id_seen',
            'consent_method' => 'written',
            'applicant_confirmed' => '1',
            'expires_at' => '2027-12-14',
        ]);
        $application = ServiceRequest::query()->sole();

        $response->assertRedirect($form)
            ->assertSessionHas('error', 'The application was saved, but its official permit could not be issued. Reopen this same form and retry; do not create a duplicate application.');
        $this->assertSame(ServiceRequest::PROCESSING, $application->status);
        $this->assertSame($staff->id, $application->processed_by);
        $this->assertDatabaseCount('issued_documents', 0);
        $this->assertDatabaseCount('blockchain_records', 0);
    }

    public function test_walk_in_submission_rejects_future_birthdates_and_preserves_applicant_input(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $form = route('admin.permits.walk-in.create', 'certificate-of-indigency');

        $validation = $this->actingAs($staff)->from(route('admin.permits.index').'#new-walk-in')
            ->post(route('admin.permits.walk-in.store', 'certificate-of-indigency'), [
                'profile_name' => 'Future Applicant',
                'profile_date_of_birth' => '2027-01-01',
                'profile_civil_status' => 'Single',
                'profile_nationality' => 'Filipino',
                'profile_address' => 'Antipolo City, Rizal',
                'purpose' => 'Scholarship',
                'agree_truth' => '1',
                'submission_token' => (string) str()->uuid(),
                'verification_method' => 'original_id_seen',
                'consent_method' => 'written',
                'applicant_confirmed' => '1',
                'expires_at' => '2027-12-14',
            ])
            ->assertRedirect($form)
            ->assertSessionHasErrors('profile_date_of_birth')
            ->assertSessionHasInput('profile_name', 'Future Applicant');

        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $validation->getCookie($sessionCookie)->getValue())
            ->get($form)
            ->assertOk()
            ->assertSee('The applicant must be at least 14 years old.')
            ->assertSee('value="Future Applicant"', false);
        $this->assertDatabaseCount('service_requests', 0);
        $this->assertDatabaseCount('citizen_profiles', 0);
    }

    public function test_walk_in_date_picker_and_validation_enforce_a_minimum_age_of_14(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $form = route('admin.permits.walk-in.create', 'certificate-of-indigency');
        $url = route('admin.permits.walk-in.store', 'certificate-of-indigency');

        $this->actingAs($staff)->get($form)->assertOk()
            ->assertSee('name="profile_date_of_birth"', false)
            ->assertSee('max="2012-12-14"', false);

        $payload = [
            'profile_name' => 'Young Applicant',
            'profile_date_of_birth' => '2012-12-15',
            'profile_civil_status' => 'Single',
            'profile_nationality' => 'Filipino',
            'profile_address' => 'Antipolo City, Rizal',
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'submission_token' => (string) str()->uuid(),
            'verification_method' => 'barangay_record_checked',
            'consent_method' => 'verbal',
            'applicant_confirmed' => '1',
            'expires_at' => '2027-12-14',
        ];

        $this->from($form)->post($url, $payload)
            ->assertRedirect($form)
            ->assertSessionHasErrors('profile_date_of_birth');
        $this->assertDatabaseCount('service_requests', 0);

        $payload['profile_date_of_birth'] = '2012-12-14';
        $payload['submission_token'] = (string) str()->uuid();
        $this->fakeDirectWalkInIssuance();
        $response = $this->post($url, $payload);
        $application = ServiceRequest::query()->sole();

        $response->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success');
        $this->assertSame(14, $application->age);
    }

    public function test_walk_in_submission_requires_a_valid_until_date_before_issuing(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $form = route('admin.permits.walk-in.create', 'certificate-of-indigency');

        $this->actingAs($staff)->post(route('admin.permits.walk-in.store', 'certificate-of-indigency'), [
            'profile_name' => 'Walk-in Applicant',
            'profile_date_of_birth' => '1990-04-12',
            'profile_civil_status' => 'Single',
            'profile_nationality' => 'Filipino',
            'profile_address' => 'Antipolo City, Rizal',
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'submission_token' => (string) str()->uuid(),
            'verification_method' => 'original_id_seen',
            'consent_method' => 'written',
            'applicant_confirmed' => '1',
        ])->assertRedirect($form)->assertSessionHasErrors('expires_at');

        $this->assertDatabaseCount('service_requests', 0);
        $this->assertDatabaseCount('issued_documents', 0);
    }

    public function test_walk_in_staff_can_print_their_confirmed_permit_without_general_print_permission(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        config(['app.permit_mode' => 'official']);
        Storage::fake('supabase');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $document = $this->issuedWalkInDocument($staff);
        $document->blockchainRecord()->create([
            'network' => 'sepolia',
            'recorded_at' => now(),
            'tx_hash' => '0x'.str_repeat('a', 64),
        ]);

        $this->actingAs($staff)->post(route('admin.permits.walk-in.print', $document->serviceRequest), [
            'document_uuid' => $document->document_uuid,
        ])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_walk_in_staff_cannot_print_another_staffs_permit_without_general_print_permission(): void
    {
        $owner = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $otherStaff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $application = ServiceRequest::factory()->create([
            'user_id' => null,
            'submission_channel' => 'walk_in',
            'submitted_by' => $owner->id,
            'status' => ServiceRequest::APPROVED,
        ]);

        $this->actingAs($otherStaff)->post(route('admin.permits.walk-in.print', $application))
            ->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');
    }

    public function test_walk_in_print_is_blocked_until_the_permit_is_confirmed_on_blockchain(): void
    {
        $this->travelTo('2026-12-14 12:00:00');
        config(['app.permit_mode' => 'official']);
        Storage::fake('supabase');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $document = $this->issuedWalkInDocument($staff);

        $this->actingAs($staff)->post(route('admin.permits.walk-in.print', $document->serviceRequest), [
            'document_uuid' => $document->document_uuid,
        ])->assertStatus(423);
    }

    public function test_permit_detail_is_safe_for_an_accountless_walk_in(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review'],
        ]);
        $resident = $this->resident($staff);
        $application = ServiceRequest::factory()->create([
            'user_id' => null,
            'citizen_profile_id' => $resident->id,
            'submission_channel' => 'walk_in',
            'submitted_by' => $staff->id,
            'verification_method' => 'original_id_seen',
            'identity_checked_by' => $staff->id,
            'identity_checked_at' => now(),
            'consent_method' => 'verbal',
            'consent_confirmed_by' => $staff->id,
            'consent_confirmed_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('admin.permits.show', $application))
            ->assertOk()
            ->assertSee($resident->resident_number)
            ->assertSee('Assisted submission');
    }

    public function test_assigned_staff_can_assist_an_accountless_resident_with_corrections(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.resubmission'],
        ]);
        $resident = $this->resident($staff);
        $application = ServiceRequest::factory()->create([
            'user_id' => null,
            'citizen_profile_id' => $resident->id,
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            'submission_channel' => 'walk_in',
            'status' => ServiceRequest::RESUBMISSION_REQUIRED,
            'processed_by' => $staff->id,
            'details' => ['purpose' => 'Scholarship'],
            'purpose' => 'Scholarship',
        ]);
        $revision = $application->revisions()->create([
            'requested_by' => $staff->id,
            'reviewer_name' => $staff->name,
            'items' => ['purpose' => ['label' => 'Purpose', 'note' => 'Select the correct purpose.', 'old' => 'Scholarship']],
        ]);

        $this->actingAs($staff)->get(route('admin.permits.assisted-resubmission.edit', $application))
            ->assertOk()->assertSee('Work with the resident');
        $this->actingAs($staff)->post(route('admin.permits.assisted-resubmission.submit', $application), [
            'revision' => $revision->id,
            'corrections' => ['purpose' => 'Medical Assistance'],
        ])->assertRedirect(route('admin.permits.show', $application));

        $this->assertSame(ServiceRequest::PENDING, $application->fresh()->status);
        $this->assertNull($application->fresh()->processed_by);
        $this->assertSame('Medical Assistance', $application->fresh()->purpose);
        $this->assertNotNull($revision->fresh()->submitted_at);
    }

    public function test_physical_release_requires_a_confirmed_chain_record_and_cannot_be_duplicated(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.release'],
        ]);
        $application = ServiceRequest::factory()->create([
            'status' => ServiceRequest::APPROVED,
            'approved_at' => now(),
        ]);
        $document = IssuedDocument::query()->create([
            'service_request_id' => $application->id,
            'document_uuid' => (string) str()->uuid(),
            'document_number' => 'PERMIT-TEST-001',
            'version' => 1,
            'disk' => 'supabase',
            'file_path' => 'issued-documents/test.pdf',
            'file_hash' => str_repeat('a', 64),
            'issued_at' => now(),
        ]);
        $releaseUrl = route('admin.permits.release', $application);
        $recordUrl = route('admin.document-authentication.index', ['document' => $document->id]);
        $release = ['document_id' => $document->id, 'release_method' => 'resident_pickup'];

        $this->actingAs($staff)->post($releaseUrl, $release)
            ->assertRedirect($recordUrl)
            ->assertSessionHas('error');
        $this->assertNull($document->fresh()->released_at);

        BlockchainRecord::query()->create([
            'issued_document_id' => $document->id,
            'network' => 'sepolia',
            'tx_hash' => '0x'.str_repeat('a', 64),
            'recorded_at' => now(),
        ]);
        $this->actingAs($staff)->post($releaseUrl, $release)
            ->assertRedirect($recordUrl)
            ->assertSessionHas('success');
        $this->assertSame($staff->id, $document->fresh()->released_by);
        $this->assertSame('resident_pickup', $document->fresh()->release_method);
        $this->assertNotNull($document->fresh()->released_at);

        $this->actingAs($staff)->post($releaseUrl, [...$release, 'release_method' => 'authorized_representative'])
            ->assertRedirect($recordUrl)
            ->assertSessionHas('error');
        $this->assertSame('resident_pickup', $document->fresh()->release_method);
    }

    public function test_accountless_walk_in_uses_the_existing_approval_document_and_blockchain_queue(): void
    {
        Storage::fake('supabase');
        Queue::fake();
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.approve'],
        ]);
        $resident = $this->resident($staff);
        $application = ServiceRequest::factory()->create([
            'user_id' => null,
            'citizen_profile_id' => $resident->id,
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            'submission_channel' => 'walk_in',
            'status' => ServiceRequest::PROCESSING,
            'processed_by' => $staff->id,
            'purpose' => 'Scholarship',
            'details' => ['purpose' => 'Scholarship', 'nationality' => 'Filipino'],
        ]);
        $this->mock(BlockchainRegistry::class)->shouldReceive('contractInfo')->once()->andReturn(['paused' => false]);

        $this->actingAs($staff)->post(route('admin.permits.approve', $application), [
            'expires_at' => now()->addYear()->toDateString(),
        ])->assertRedirect(route('admin.permits.show', $application))->assertSessionHas('success');

        $this->assertSame(ServiceRequest::APPROVED, $application->fresh()->status);
        $this->assertNull($application->fresh()->user_id);
        $document = $application->issuedDocuments()->sole();
        $this->assertTrue(Storage::disk('supabase')->exists($document->file_path));
        $this->assertDatabaseHas('blockchain_records', ['issued_document_id' => $document->id]);
        Queue::assertPushed(RecordPermitOnBlockchain::class);
    }

    public static function cedulaBirthdays(): array
    {
        return [
            'accountless turns 60 today' => [false, '1966-12-15', 500],
            'accountless still 59' => [false, '1966-12-16', 1000],
            'registered over 60' => [true, '1956-12-15', 500],
            'registered still 59' => [true, '1966-12-16', 1000],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cedulaBirthdays')]
    public function test_walk_in_cedula_uses_verified_birthdate(bool $registered, string $birthday, int $due): void
    {
        $this->travelTo('2026-12-15 12:00:00');
        $this->seed(\Database\Seeders\BarangayFeeSeeder::class);
        $staff = User::factory()->create(['role'=>'staff','permissions'=>['permits.review','permits.walk-in','users.view']]);
        $this->fakeDirectWalkInIssuance();
        $payload = [
            'profile_name'=>'Maria Santos','profile_date_of_birth'=>$birthday,
            'profile_civil_status'=>'Single','profile_nationality'=>'Filipino',
            'profile_phone'=>'9171234567','profile_address'=>'Antipolo City, Rizal',
            'occupation'=>'Teacher','annual_income'=>'50000','contact_number'=>'9171234567',
            'agree_truth'=>'1','submission_token'=>(string) str()->uuid(),
            'verification_method'=>'original_id_seen','consent_method'=>'verbal',
            'applicant_confirmed'=>'1','expires_at'=>'2027-12-15','expected_fee'=>1000,
        ];
        $url=route('admin.permits.walk-in.store','cedula');
        if ($registered) {
            $account=User::factory()->create(['role'=>'citizen','name'=>'Maria Santos','email_verified_at'=>now()]);
            $resident=$account->citizenProfile()->create(['full_name'=>'Maria Santos','date_of_birth'=>$birthday,'barangay'=>'San Luis']);
            $payload['account_match_confirmed']='1';
            $url=route('admin.permits.walk-in.registered.store',[$resident,'cedula']);
        }
        $this->actingAs($staff)->post($url,$payload)->assertSessionHasNoErrors()->assertSessionHas('success');
        $application=ServiceRequest::sole();
        $this->assertSame(1000,$application->original_fee);
        $this->assertSame($due,$application->total_due);
        $this->assertSame(1000-$due,$application->discount_amount);
        $this->assertSame('unpaid',$application->payment_status);
    }

    private function fakeDirectWalkInIssuance(): void
    {
        Storage::fake('supabase');
        Queue::fake([RecordPermitOnBlockchain::class]);
        $this->mock(BlockchainRegistry::class)
            ->shouldReceive('contractInfo')
            ->once()
            ->andReturn(['paused' => false]);
    }

    private function issuedWalkInDocument(User $staff): IssuedDocument
    {
        $application = ServiceRequest::factory()->create([
            'user_id' => null,
            'citizen_profile_id' => null,
            'submission_channel' => 'walk_in',
            'submitted_by' => $staff->id,
            'status' => ServiceRequest::PROCESSING,
            'processed_by' => $staff->id,
        ]);

        return app(DocumentIssuer::class)->issue($application, now()->addYear(), $staff->id);
    }

    private function resident(User $staff): CitizenProfile
    {
        return CitizenProfile::query()->create([
            'resident_number' => 'RES-'.strtoupper(str()->random(10)),
            'full_name' => 'Accountless Resident',
            'registered_by' => $staff->id,
            'date_of_birth' => '1990-04-12',
            'gender' => 'Female',
            'civil_status' => 'Single',
            'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo City',
            'barangay' => 'San Luis',
            'city_municipality' => 'Antipolo City',
            'province' => 'Rizal',
            'zip_code' => '1870',
            'address' => 'San Luis, Antipolo City, Rizal',
        ]);
    }
}
