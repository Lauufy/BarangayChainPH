<?php

namespace Tests\Feature\Admin;

use App\Jobs\RecordPermitOnBlockchain;
use App\Models\BlockchainRecord;
use App\Models\CitizenProfile;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BlockchainRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WalkInApplicationTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Support\WithWaivedFee;

    public function test_completing_missing_profile_details_from_permits_uses_the_directory_modal_and_returns_to_services(): void
    {
        $staff = User::factory()->create(['role' => 'admin']);
        $resident = CitizenProfile::create([
            'full_name' => 'Incomplete Resident', 'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis', 'registered_by' => $staff->id,
        ]);
        $services = route('admin.permits.walk-in.services', $resident);
        $editor = $resident->directoryUrl($staff, ['edit_resident' => $resident->id, 'return_to_walk_in' => 1]);

        $this->actingAs($staff)->get($services)->assertOk()->assertSee($editor);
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

    public function test_walk_in_register_resident_opens_the_modal_and_continues_to_service_selection(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in', 'users.view', 'residents.view', 'residents.add', 'residents.verify-in-person', 'residents.issue-sign-in'],
        ]);
        $entryUrl = route('admin.users.index', ['create' => 'resident', 'walk_in' => 1]);
        $pickerUrl = route('admin.permits.walk-in');

        $this->actingAs($staff)->get(route('admin.permits.index'))
            ->assertOk()
            ->assertSee($pickerUrl)
            ->assertDontSee($entryUrl);

        $this->get($pickerUrl)
            ->assertOk()
            ->assertSee($entryUrl);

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
        $servicesUrl = route('admin.permits.walk-in.services', $resident);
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
        $pickerUrl = route('admin.permits.walk-in');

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
            ->assertSee(route('admin.residents.index', ['walk_in' => 1]));
    }

    public function test_walk_in_picker_searches_the_resident_registry_and_respects_registration_permissions(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $resident = $this->resident($staff);
        $resident->forceFill([
            'created_at' => now()->subDay(),
            'resident_number' => 'RES-01LEGACY9K7F',
        ])->save();
        foreach (range(1, 15) as $number) {
            $this->resident($staff)->forceFill(['created_at' => now()->addSeconds($number)])->save();
        }

        $url = route('admin.permits.walk-in');
        $registerUrl = route('admin.residents.index', ['walk_in' => 1]);
        $selectUrl = route('admin.permits.walk-in.services', $resident);

        $this->actingAs($staff)->get($url)
            ->assertOk()
            ->assertSee('All Residents')
            ->assertDontSee($selectUrl, false)
            ->assertDontSee($registerUrl, false);

        $this->get(route('admin.permits.walk-in', ['search' => '9k7f']))
            ->assertOk()
            ->assertSee('Matching Residents')
            ->assertSee($selectUrl, false)
            ->assertSee('RES-01LEGACY9K7F')
            ->assertSee('name="search"', false)
            ->assertSee('maxlength="120"', false)
            ->assertSee('data-live-query-form', false)
            ->assertDontSee('data-loading-text="Searching..."', false)
            ->assertDontSee('data-table-search', false);

        $this->get(route('admin.permits.walk-in', ['search' => 'accountless resident']))
            ->assertOk()
            ->assertSee('search=accountless%20resident&amp;page=2', false);

        $this->get(route('admin.permits.walk-in', ['search' => 'accountless resident', 'page' => 2]))
            ->assertOk()
            ->assertSee($selectUrl, false);

        $registrar = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in', 'residents.view', 'residents.add'],
        ]);

        $this->actingAs($registrar)->get(route('admin.permits.walk-in', ['search' => 'No such resident']))
            ->assertOk()
            ->assertSee('No matching residents found.')
            ->assertSee($registerUrl, false);
    }

    public function test_walk_in_form_back_link_uses_the_residents_service_picker_for_admin_and_staff(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $actor = User::factory()->create([
                'role' => $role,
                'permissions' => ['permits.review', 'permits.walk-in'],
            ]);
            $resident = $this->resident($actor);
            $services = route('admin.permits.walk-in.services', $resident);
            $form = route('admin.permits.walk-in.create', [$resident, 'certificate-of-indigency']);

            $this->actingAs($actor)->get($form)->assertOk()
                ->assertSee('id="back-button" href="'.$services.'"', false)
                ->assertSee('>Back</a>', false)
                ->assertDontSee(route('citizen.services'));
            $this->get($services)->assertOk()->assertSee('Choose Barangay Service');
        }
    }

    public function test_authorized_staff_can_submit_an_accountless_walk_in_and_print_its_acknowledgment(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $resident = $this->resident($staff);
        \App\Models\ServiceFee::create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY, 'amount' => '25.50',
            'updated_by' => User::factory()->create(['role' => 'admin'])->id,
        ]);

        $response = $this->actingAs($staff)->post(route('admin.permits.walk-in.store', [$resident, 'certificate-of-indigency']), [
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'verification_method' => 'original_id_seen',
            'consent_method' => 'verbal',
            'resident_confirmed' => '1',
        ]);

        $application = ServiceRequest::query()->firstOrFail();
        $response->assertRedirect(route('admin.permits.walk-in.acknowledgment', $application));
        $this->assertNull($application->user_id);
        $this->assertSame($resident->id, $application->citizen_profile_id);
        $this->assertSame('walk_in', $application->submission_channel);
        $this->assertSame($staff->id, $application->submitted_by);
        $this->assertSame('original_id_seen', $application->verification_method);
        $this->assertSame($staff->id, $application->identity_checked_by);
        $this->assertNotNull($application->identity_checked_at);
        $this->assertSame('verbal', $application->consent_method);
        $this->assertSame($staff->id, $application->consent_confirmed_by);
        $this->assertSame(ServiceRequest::PENDING, $application->status);
        $this->assertDatabaseCount('tickets', 0);

        $this->actingAs($staff)->get(route('admin.permits.walk-in.acknowledgment', $application))
            ->assertOk()
            ->assertSee($application->reference_number)
            ->assertSee($resident->resident_number)
            ->assertSee($staff->name);

        $this->assertSame('25.50', $application->latestPayment->amount);
        $cashier = User::factory()->create(['role' => 'staff', 'permissions' => ['payments.view', 'payments.confirm-cash']]);
        $this->actingAs($cashier)->post(route('admin.payments.counter.cash', $application), [
            'confirmed' => '1', 'amount_received' => '30', 'reference_number' => $application->latestPayment->reference_number,
        ])->assertSessionHas('cash_receipt');
        $this->assertSame('4.50', $application->fresh()->latestPayment->change);
    }

    public function test_walk_in_submission_rejects_missing_resident_confirmation_and_duplicate_open_requests(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.walk-in'],
        ]);
        $resident = $this->resident($staff);
        $form = route('admin.permits.walk-in.create', [$resident, 'certificate-of-indigency']);
        $services = route('admin.permits.walk-in.services', $resident);
        $url = route('admin.permits.walk-in.store', [$resident, 'certificate-of-indigency']);
        $payload = [
            'purpose' => 'Scholarship',
            'agree_truth' => '1',
            'verification_method' => 'original_id_seen',
            'consent_method' => 'written',
        ];

        $this->actingAs($staff)->from(route('citizen.services'))
            ->post($url, $payload)
            ->assertRedirect($form)
            ->assertSessionHasErrors('resident_confirmed')
            ->assertSessionHasInput('purpose', 'Scholarship');
        $this->get($form)->assertOk()
            ->assertSee('id="back-button" href="'.$services.'"', false)
            ->assertDontSee(route('citizen.services'));
        $this->assertDatabaseCount('service_requests', 0);

        $payload['resident_confirmed'] = '1';
        $this->actingAs($staff)->post($url, $payload)->assertRedirect();
        $this->actingAs($staff)->from(route('citizen.services'))
            ->post($url, $payload)
            ->assertRedirect($form)
            ->assertSessionHas('error');
        $this->assertDatabaseCount('service_requests', 1);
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

        $this->waiveFixtureFee($application);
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
