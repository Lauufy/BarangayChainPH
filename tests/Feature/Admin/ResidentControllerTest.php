<?php

namespace Tests\Feature\Admin;

use App\Models\CitizenProfile;
use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResidentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_register_and_search_for_a_resident_without_an_account(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'residents.add']]);

        $this->actingAs($staff)->post(route('admin.residents.store'), [
            'full_name' => 'Maria Santos',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
            'contact_phone' => '09171234567',
        ])->assertRedirect(route('admin.residents.index'))
            ->assertSessionHas('success');

        $profile = CitizenProfile::query()->firstOrFail();
        $this->assertNull($profile->user_id);
        $this->assertSame($staff->id, $profile->registered_by);
        $year = $profile->created_at->setTimezone('Asia/Manila')->year;
        $this->assertMatchesRegularExpression('/\ACTZ-'.$year.'-01-[A-Z]{4}\z/', $profile->resident_number);
        $this->assertSame('+639171234567', $profile->contact_phone);

        $this->actingAs($staff)->get(route('admin.residents.index', ['search' => strtolower(substr($profile->resident_number, -4))]))
            ->assertOk()->assertSee('Maria Santos')->assertSee($profile->resident_number);
    }

    public function test_staff_can_register_and_verify_a_resident_with_transient_front_and_back_id_captures(): void
    {
        Storage::fake('supabase');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['residents.view', 'residents.add', 'residents.verify-in-person'],
        ]);
        $payload = $this->residentIdCapturePayload();
        $payload['document'] = UploadedFile::fake()->image('front.jpg');
        $payload['document_back'] = UploadedFile::fake()->image('back.jpg');
        $userCount = User::query()->count();
        $url = route('admin.residents.register-with-id');

        $this->actingAs($staff)->get($url)->assertOk()
            ->assertSee('Capture ID front and back')
            ->assertSee('data-id-upload="front"', false)
            ->assertSee('data-id-upload="back"', false)
            ->assertSee('name="account_not_found"', false)
            ->assertSee('name="id_capture_consent"', false);

        $response = $this->post(route('admin.residents.store-with-id'), $payload);
        $resident = CitizenProfile::query()->sole();
        $verification = $resident->identityVerifications()->sole();

        $response->assertRedirect(route('admin.residents.index', ['view_resident' => $resident->id]))
            ->assertSessionHas('success');
        $this->assertSame($staff->id, $resident->registered_by);
        $this->assertNull($resident->user_id);
        $this->assertSame('+639171234567', $resident->contact_phone);
        $this->assertSame($userCount, User::query()->count());
        $this->assertSame(IdentityVerification::IN_PERSON, $verification->verification_method);
        $this->assertSame(IdentityVerification::VERIFIED, $verification->status);
        $this->assertSame($staff->id, $verification->reviewed_by);
        $this->assertNotNull($verification->reviewed_at);
        $this->assertTrue($verification->consented_at->equalTo($verification->reviewed_at));
        $this->assertSame([
            'name' => 'Ana Reyes',
            'date_of_birth' => '1995-09-14',
        ], $verification->approved_identity);
        $this->assertNull($verification->user_id);
        $this->assertNull($verification->selfie_path);
        $this->assertNull($verification->document_type);
        $this->assertNull($verification->document_path);
        $this->assertNull($verification->document_back_key);
        $this->assertSame([], Storage::disk('supabase')->allFiles());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'identity_verifications.created',
            'subject_id' => (string) $verification->id,
            'user_id' => $staff->id,
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.identity-verification.show', $verification))
            ->assertOk()
            ->assertSee('No selfie or ID capture images are retained for this record.')
            ->assertSee('ID capture images were not retained.')
            ->assertDontSee('Submitted before the selfie step was added.');
    }

    public function test_staff_id_registration_requires_consent_and_both_id_sides(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['residents.view', 'residents.add', 'residents.verify-in-person'],
        ]);
        $payload = $this->residentIdCapturePayload();
        $payload['document'] = UploadedFile::fake()->image('front.jpg');
        unset($payload['id_capture_consent']);

        $this->actingAs($staff)->from(route('admin.residents.register-with-id'))
            ->post(route('admin.residents.store-with-id'), $payload)
            ->assertRedirect(route('admin.residents.register-with-id'))
            ->assertSessionHasErrors([
                'id_capture_consent' => 'The applicant must consent to the in-person ID verification.',
                'document_back' => 'Capture or upload the back of the applicant’s ID.',
            ]);

        $this->assertDatabaseCount('citizen_profiles', 0);
        $this->assertDatabaseCount('identity_verifications', 0);
    }

    public function test_passport_registration_does_not_require_a_back_image(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['residents.view', 'residents.add', 'residents.verify-in-person'],
        ]);
        $payload = $this->residentIdCapturePayload();
        $payload['document_type'] = 'Passport';
        $payload['document'] = UploadedFile::fake()->image('passport.jpg');

        $this->actingAs($staff)->post(route('admin.residents.store-with-id'), $payload)
            ->assertRedirect();

        $this->assertDatabaseCount('citizen_profiles', 1);
        $this->assertDatabaseCount('identity_verifications', 1);
    }

    public function test_resident_contact_phone_validates_edits_and_preserves_an_unchanged_legacy_number(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = CitizenProfile::create([
            'full_name' => 'Legacy Contact',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
            'contact_phone' => '02 8123 4567',
        ]);
        $url = route('admin.residents.update', $resident);
        $details = ['full_name' => 'Updated Contact', 'date_of_birth' => '1990-04-12', 'barangay' => 'San Luis'];

        $this->actingAs($admin)->patch($url, $details + [
            'contact_phone' => '9171234567 ext',
        ])->assertSessionHasErrorsIn('editResident', ['contact_phone']);
        $this->assertSame('02 8123 4567', $resident->fresh()->contact_phone);

        $this->patch($url, $details + ['contact_phone' => '02 8123 4567'])
            ->assertSessionHas('success');
        $this->assertSame('Updated Contact', $resident->fresh()->full_name);
        $this->assertSame('02 8123 4567', $resident->fresh()->contact_phone);

        $this->patch($url, $details + ['contact_phone' => '0917 123 4567'])
            ->assertSessionHas('success');
        $this->assertSame('+639171234567', $resident->fresh()->contact_phone);
    }

    public function test_citizen_selection_in_user_management_registers_a_profile_without_creating_a_login_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $existingUsers = User::query()->count();

        $this->actingAs($admin)->get(route('admin.users.index', ['create' => 'resident']))
            ->assertOk()
            ->assertSee('Create account or resident record')
            ->assertSee('This registers a resident only.')
            ->assertSee('Resident profile')
            ->assertSeeInOrder(['id="createUserProvince"', 'id="createUserCity"', 'id="createUserBarangay"'], false)
            ->assertSee('<option value="Rizal" selected>', false)
            ->assertSee('<option value="City of Antipolo" selected>', false)
            ->assertSee('<option value="San Luis" selected>', false)
            ->assertSee('value="Others"', false);

        $response = $this->actingAs($admin)->post(route('admin.residents.store'), [
            'role' => 'citizen',
            'user_module_return' => '1',
            'full_name' => 'Accountless Maria Santos',
            'date_of_birth' => '1990-04-12',
            'gender' => 'Others',
            'civil_status' => 'Single',
            'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo City',
            'barangay' => 'San Luis',
            'city_municipality' => 'Antipolo City',
            'province' => 'Rizal',
            'zip_code' => '1870',
            'house_number' => '12',
            'street' => 'Rizal Street',
            'contact_phone' => '09171234567',
            'contact_email' => 'maria@example.test',
        ])->assertRedirect();

        $profile = CitizenProfile::query()->sole();
        $response->assertRedirect(route('admin.users.index', [
            'users_tab' => 'citizens',
            'take_photo' => $profile->id,
            'issue_on_verification' => $profile->registrationIssuanceToken($admin),
        ]));
        $this->assertNull($profile->user_id);
        $this->assertSame($admin->id, $profile->registered_by);
        $this->assertSame('Others', $profile->gender);
        $this->assertMatchesRegularExpression('/\ACTZ-\d{4}-01-[A-Z]{4}\z/', $profile->resident_number);
        $this->assertSame('Filipino', $profile->nationality);
        $this->assertSame('12, Rizal Street, San Luis, Antipolo City, Rizal, 1870', $profile->address);
        $this->assertSame($existingUsers, User::query()->count());
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get(route('sync.version', ['scope' => 'admin']))->assertOk();
        $page = $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertViewHas('photoResident', fn (?CitizenProfile $resident) => $resident?->is($profile))
            ->assertSee(route('admin.residents.verify-in-person', $profile));
        $this->assertMatchesRegularExpression('/id="takeResidentPhotoModal"[^>]*class="flex /', $page->getContent());
    }

    public function test_resident_only_staff_returns_to_the_registry_with_the_photo_modal_open(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['residents.view', 'residents.add', 'residents.verify-in-person'],
        ]);

        $response = $this->actingAs($staff)->post(route('admin.residents.store'), [
            'full_name' => 'Resident Registry Sample',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);

        $resident = CitizenProfile::query()->sole();
        $page = $this->get(route('admin.residents.index', ['take_photo' => $resident->id]))
            ->assertOk()->assertViewHas('photoResident', fn (?CitizenProfile $target) => $target?->is($resident));
        $response->assertRedirect(route('admin.residents.index', ['take_photo' => $resident->id]));
        $this->assertMatchesRegularExpression('/id="takeResidentPhotoModal"[^>]*class="flex /', $page->getContent());
    }

    public function test_staff_verify_an_accountless_resident_immediately_and_can_record_a_new_photo_check(): void
    {
        Storage::fake('supabase');
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'residents.verify-in-person']]);
        $resident = CitizenProfile::create([
            'full_name' => 'Ana Reyes',
            'date_of_birth' => '1995-09-14',
            'registered_by' => $staff->id,
        ]);
        $details = route('admin.residents.index', ['view_resident' => $resident->id]);
        $directory = $resident->directoryUrl($staff);
        $verify = route('admin.residents.verify-in-person', $resident);
        $data = [
            'original_id_checked' => 1,
            'name_and_birth_date_confirmed' => 1,
            'photo_consent' => 1,
            'verification_version' => $resident->inPersonVerificationVersion(),
        ];

        $this->actingAs($staff)->get($details)->assertOk()->assertSee('Take Resident Photo');
        $this->post($verify, $data + ['photo' => UploadedFile::fake()->image('photo.jpg')])
            ->assertRedirect($directory)->assertSessionHas('success');

        $record = $resident->identityVerifications()->sole();
        $this->assertSame(IdentityVerification::VERIFIED, $resident->fresh()->identityStatus());
        $this->assertSame(IdentityVerification::IN_PERSON, $record->verification_method);
        $this->assertSame($staff->id, $record->reviewed_by);
        $this->assertNotNull($record->reviewed_at);
        $this->assertTrue($record->consented_at->equalTo($record->reviewed_at));
        $this->assertSame(['name' => 'Ana Reyes', 'date_of_birth' => '1995-09-14'], $record->approved_identity);
        $this->assertNull($record->user_id);
        $this->assertNull($record->document_type);
        $this->assertNull($record->document_path);
        $this->assertNull($record->ocr_status);
        Storage::disk('supabase')->assertExists($record->selfie_path);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'identity_verifications.created',
            'subject_id' => (string) $record->id,
            'user_id' => $staff->id,
        ]);
        $this->get($details)->assertOk()->assertSee('Verified by')->assertSee($staff->name)
            ->assertDontSeeText('Retake Resident Photo')->assertDontSeeText('Take Resident Photo')
            ->assertDontSeeText('Edit Resident Details');

        $this->post($verify, $data + ['photo' => UploadedFile::fake()->image('duplicate.jpg')])
            ->assertSessionHasErrors('verification_version', null, 'residentPhoto');
        $this->assertDatabaseCount('identity_verifications', 1);
        $this->assertCount(1, Storage::disk('supabase')->allFiles());

        $data['verification_version'] = $resident->fresh()->inPersonVerificationVersion();
        $this->post($verify, $data + ['photo' => UploadedFile::fake()->image('retake.jpg')])
            ->assertRedirect($directory)->assertSessionHas('success');
        $this->assertDatabaseCount('identity_verifications', 2);
        $this->assertNotSame($record->id, $resident->fresh()->latestIdentityVerification->id);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.users.sections.table', ['users_tab' => 'citizens']))
            ->assertOk()->assertSeeInOrder([$resident->full_name, 'Sign-in details not issued'])
            ->assertDontSee('Identity: Verified')
            ->assertSee('data-modal-open="editResidentDetailsModal"', false)
            ->assertSee('data-resident-update-url="'.route('admin.residents.update', $resident).'"', false)
            ->assertViewHas('directoryRecords', fn ($records) => $records->get('resident-'.$resident->id)['resident_photo_url'] === null);
        $this->get(route('admin.identity-verification.sections.table'))
            ->assertOk()->assertSee($resident->full_name);
        $this->get(route('admin.identity-verification.show', $record))
            ->assertOk()->assertSee('In-person check')->assertDontSee('ID image deleted');
        $this->post(route('admin.identity-verification.approve', $record))->assertStatus(409);
    }

    public function test_in_person_verification_requires_permission_and_complete_evidence(): void
    {
        Storage::fake('supabase');
        $registrar = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'residents.add']]);
        $this->actingAs($registrar)->post(route('admin.residents.store'), [
            'full_name' => 'Ana Reyes',
            'date_of_birth' => '1995-09-14',
            'barangay' => 'San Luis',
        ])->assertRedirect(route('admin.residents.index'))->assertSessionMissing('resident_photo_id');

        $resident = CitizenProfile::query()->sole();
        $verify = route('admin.residents.verify-in-person', $resident);
        $this->post($verify)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->get(route('admin.residents.index', ['take_photo' => $resident->id]))
            ->assertOk()->assertDontSee('id="takeResidentPhotoModal"', false);
        $this->get(route('admin.residents.index'))->assertOk()->assertDontSee('Take Resident Photo');

        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'residents.verify-in-person']]);
        $this->actingAs($staff)->post($verify, ['original_id_checked' => '1', 'photo' => UploadedFile::fake()->create('id.pdf')])
            ->assertSessionHasErrors([
                'name_and_birth_date_confirmed', 'photo_consent' => 'Confirm that the resident consented to the photo.', 'photo', 'verification_version',
            ], null, 'residentPhoto')
            ->assertSessionHasInput('original_id_checked', '1')
            ->assertSessionHas('resident_photo_id', $resident->id);
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get(route('admin.residents.index'))->assertOk()
            ->assertSee('Confirm that the resident consented to the photo.');
        $this->assertDatabaseCount('identity_verifications', 0);
        $this->assertSame('unverified', $resident->fresh()->identityStatus());
        $this->assertSame([], Storage::disk('supabase')->allFiles());
    }

    public function test_in_person_verification_supports_the_existing_channel_and_evidence_constraints(): void
    {
        Schema::table('identity_verifications', function (Blueprint $table): void {
            $table->string('channel')->default('online');
            $table->text('observed_identity')->nullable();
        });
        // Mirror the hosted database's accountless verification requirements on isolated SQLite.
        DB::statement(<<<'SQL'
            CREATE TRIGGER require_in_person_evidence BEFORE INSERT ON identity_verifications
            WHEN NEW.user_id IS NULL AND (
                NEW.channel <> 'in_person' OR NEW.citizen_profile_id IS NULL OR NEW.observed_identity IS NULL
            )
            BEGIN
                SELECT RAISE(ABORT, 'An accountless verification needs in-person evidence.');
            END
            SQL);

        Storage::fake('supabase');
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = CitizenProfile::create([
            'full_name' => 'In Person Resident',
            'date_of_birth' => '1995-09-14',
            'registered_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('admin.residents.verify-in-person', $resident), [
            'original_id_checked' => 1,
            'name_and_birth_date_confirmed' => 1,
            'photo_consent' => 1,
            'verification_version' => $resident->inPersonVerificationVersion(),
            'photo' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertRedirect($resident->directoryUrl($admin))->assertSessionHas('success');

        $record = $resident->identityVerifications()->sole();
        $this->assertSame(IdentityVerification::IN_PERSON, $record->channel);
        $this->assertSame(IdentityVerification::VERIFIED, $record->status);
        $this->assertSame($record->approved_identity, $record->observed_identity);
        $this->assertStringNotContainsString($resident->full_name, $record->getRawOriginal('observed_identity'));
        $this->assertArrayNotHasKey('observed_identity', $record->toArray());
        $audit = DB::table('audit_logs')->where('action', 'identity_verifications.created')->first();
        $this->assertStringNotContainsString('observed_identity', $audit->new_values);
        Storage::disk('supabase')->assertExists($record->selfie_path);
    }

    public function test_resident_numbers_follow_manila_registration_years_and_expand_after_99(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31T15:59:59Z'));

        $first = CitizenProfile::query()->create(['full_name' => 'First Resident']);
        $second = CitizenProfile::query()->create(['full_name' => 'Second Resident']);

        $this->assertMatchesRegularExpression('/\ACTZ-2026-01-[A-Z]{4}\z/', $first->resident_number);
        $this->assertMatchesRegularExpression('/\ACTZ-2026-02-[A-Z]{4}\z/', $second->resident_number);

        DB::table('resident_number_counters')->where('registration_year', 2026)->update(['last_number' => 99]);

        $hundredth = CitizenProfile::query()->create(['full_name' => 'Hundredth Resident']);
        $this->assertMatchesRegularExpression('/\ACTZ-2026-100-[A-Z]{4}\z/', $hundredth->resident_number);

        $this->travelTo(CarbonImmutable::parse('2026-12-31T16:00:00Z'));

        $nextYear = CitizenProfile::query()->create(['full_name' => 'New Year Resident']);
        $this->assertMatchesRegularExpression('/\ACTZ-2027-01-[A-Z]{4}\z/', $nextYear->resident_number);
        $this->assertSame(2027, $nextYear->refresh()->created_at->setTimezone('Asia/Manila')->year);
        $this->assertSame($first->resident_number, $first->fresh()->resident_number);
    }

    public function test_duplicate_resident_candidates_are_rejected_without_creating_a_second_profile(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view', 'residents.add']]);
        CitizenProfile::query()->create([
            'full_name' => 'Maria Santos',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
            'registered_by' => $staff->id,
        ]);

        $this->actingAs($staff)->from(route('admin.residents.index'))->post(route('admin.residents.store'), [
            'full_name' => ' maria santos ',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'san luis',
        ])->assertRedirect(route('admin.residents.index'))
            ->assertSessionHasErrors('full_name')
            ->assertSessionHasInput('full_name', 'maria santos');

        $this->assertDatabaseCount('citizen_profiles', 1);
    }

    public function test_resident_profile_updates_and_displays_linked_application_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $profile = $citizen->citizenProfile()->create([
            'full_name' => $citizen->name,
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);
        $application = ServiceRequest::factory()->for($citizen)->create(['citizen_profile_id' => $profile->id]);

        $this->actingAs($admin)->get(route('admin.residents.index', ['view_resident' => $profile->id]))
            ->assertOk()->assertSee('id="residentDirectoryDetailsModal"', false)
            ->assertSee($profile->resident_number)->assertSee($application->reference_number);
        $this->assertFalse(Route::has('admin.residents.show'));
        $this->get($profile->directoryUrl($admin, ['edit_resident' => $profile->id]))
            ->assertOk()->assertSee('id="editResidentDetailsModal"', false)
            ->assertSee('id="resident-edit-number" name="display_resident_id" type="text"', false)
            ->assertSee('value="'.$profile->resident_number.'"', false);

        $this->actingAs($admin)->patch(route('admin.residents.update', $profile), [
            'full_name' => 'Maria Santos Updated',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
            'gender' => 'Others',
            'contact_email' => 'maria@example.test',
        ])->assertRedirect($profile->directoryUrl($admin));

        $this->assertSame('Maria Santos Updated', $profile->fresh()->full_name);
        $this->assertSame('maria@example.test', $profile->fresh()->contact_email);
        $this->assertSame('Others', $profile->fresh()->gender);
        $this->assertSame($profile->id, $application->fresh()->citizen_profile_id);
    }

    public function test_inline_edit_opens_on_the_directory_and_recovers_input_after_a_validation_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = CitizenProfile::create([
            'full_name' => 'Original resident', 'date_of_birth' => '1990-04-12', 'barangay' => 'San Luis',
        ]);
        $directory = route('admin.users.index', ['full' => 1, 'users_tab' => 'citizens', 'citizen_page' => 1]);
        $update = route('admin.residents.update', $resident);

        $page = $this->actingAs($admin)->get($directory)->assertOk()
            ->assertSee('data-modal-open="editResidentDetailsModal"', false)
            ->assertSee('data-resident-update-url="'.$update.'"', false)
            ->assertDontSee($resident->directoryUrl($admin, ['edit_resident' => $resident->id]));
        $this->assertMatchesRegularExpression('/id="editResidentDetailsModal"[^>]*class="hidden /', $page->getContent());

        $this->from($directory)->patch($update, [
            'inline_resident_edit' => 1, 'full_name' => 'Corrected resident', 'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis', 'contact_email' => 'invalid',
        ])->assertRedirect($directory)->assertSessionHasErrorsIn('editResident', 'contact_email');
        $invalid = $this->withCookie(config('session.cookie'), session()->getId())->get($directory)->assertOk()
            ->assertSee('value="Corrected resident"', false);
        $this->assertMatchesRegularExpression('/id="editResidentDetailsModal"[^>]*class="flex /', $invalid->getContent());

        $this->from($directory)->patch($update, [
            'inline_resident_edit' => 1, 'full_name' => 'Corrected resident', 'date_of_birth' => '1990-04-12', 'barangay' => 'San Luis',
        ])->assertRedirect($directory);
        $this->assertSame('Corrected resident', $resident->fresh()->full_name);
    }

    public function test_staff_without_resident_permissions_cannot_view_or_register_residents(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);

        $this->actingAs($staff)->get(route('admin.residents.index'))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs($staff)->post(route('admin.residents.store'), [])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');

        $registrar = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['residents.view', 'residents.add'],
        ]);
        $this->actingAs($registrar)->get(route('admin.residents.register-with-id'))
            ->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');
        $this->post(route('admin.residents.store-with-id'), [])
            ->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');

        $this->assertDatabaseCount('citizen_profiles', 0);
    }

    public function test_resident_registry_uses_the_combined_directory_for_account_managers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $resident = CitizenProfile::query()->create([
            'full_name' => 'Directory Resident',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Citizen & Roles')
            ->assertSee('New User or Resident');
        $this->actingAs($admin)->get(route('admin.residents.index'))
            ->assertRedirect(route('admin.users.index', ['users_tab' => 'citizens']));
        $this->actingAs($admin)->get(route('admin.users.sections.table', ['users_tab' => 'citizens']))
            ->assertOk()->assertSee('Directory Resident')->assertSee($resident->resident_number);
    }

    public function test_resident_only_staff_uses_the_shared_directory_table(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['residents.view']]);
        $resident = CitizenProfile::query()->create([
            'full_name' => 'Registry Only Resident',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);

        $this->actingAs($staff)->get(route('admin.residents.index'))
            ->assertOk()
            ->assertSee('ID')
            ->assertSee('Account / Name')
            ->assertSee('Registry Only Resident')
            ->assertSee('data-card-reference', false)
            ->assertSee('View Details')
            ->assertSee($resident->resident_number);
    }

    public function test_account_deletion_unlinks_but_preserves_the_resident_profile(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen', 'name' => 'Linked Resident']);
        $profile = $citizen->citizenProfile()->create([
            'full_name' => $citizen->name,
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $citizen))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $citizen->id]);
        $this->assertDatabaseHas('citizen_profiles', [
            'id' => $profile->id,
            'user_id' => null,
            'full_name' => 'Linked Resident',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function residentIdCapturePayload(): array
    {
        return [
            'full_name' => 'Ana Reyes',
            'date_of_birth' => '1995-09-14',
            'barangay' => 'San Luis',
            'contact_phone' => '09171234567',
            'contact_email' => 'ana@example.test',
            'gender' => 'Female',
            'civil_status' => 'Single',
            'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo City',
            'city_municipality' => 'Antipolo City',
            'province' => 'Rizal',
            'zip_code' => '1870',
            'account_not_found' => '1',
            'original_id_checked' => '1',
            'id_capture_consent' => '1',
            'document_type' => 'Philippine National ID',
        ];
    }
}
