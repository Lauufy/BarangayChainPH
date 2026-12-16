<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\User;
use App\Notifications\EmailVerificationOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProfileAndEmployeeLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_sees_its_database_role_and_shared_security_controls(): void
    {
        foreach (['admin', 'staff', 'citizen'] as $role) {
            $user = User::factory()->create([
                'name' => ucfirst($role).' Profile User',
                'email' => $role.'-profile@example.com',
                'role' => $role,
                'two_factor_enabled' => false,
            ]);

            $response = $this->actingAs($user)->get(route($role === 'citizen' ? 'citizen.profile' : 'admin.profile'));

            $response->assertOk()
                ->assertSee(ucfirst($role))
                ->assertSee($user->name)
                ->assertSee($user->email)
                ->assertSee('Account Security')
                ->assertSee('Change Password')
                ->assertSee('Two-Factor Authentication')
                ->assertSee('profile-password-modal')
                ->assertSee('name="current_password"', false)
                ->assertSee('name="password_confirmation"', false)
                ->assertSee('disabled');

            if ($role !== 'citizen') {
                $response
                ->assertSee('profile-two-factor-modal')
                ->assertSee('data-modal-open="profile-two-factor-modal"', false)
                ->assertSee('data-password-toggle="two-factor-password"', false)
                ->assertSee('Employment')->assertSee('Employee ID');
            } else {
                $response->assertDontSee('profile-two-factor-modal')->assertSee('A verification code is required')->assertSee('Account Information')
                    ->assertSee('Profile editing is available only after your identity verification is approved.');
            }
        }
    }

    public function test_citizen_can_change_password_and_rejects_wrong_or_mismatched_inputs(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.pwnedpasswords.com/range/*' => Http::response('')]);
        $user = User::factory()->create([
            'role' => 'citizen',
            'email' => 'password-citizen@example.com',
            'password' => 'OldPassword123!',
            'two_factor_enabled' => false,
        ]);

        $this->actingAs($user)
            ->put(route('citizen.profile.password'), [
                '_form' => 'password',
                'current_password' => 'WrongPassword123!',
                'password' => 'NewSecure123!',
                'password_confirmation' => 'NewSecure123!',
            ])->assertSessionHasErrors('current_password');

        $this->put(route('citizen.profile.password'), [
            '_form' => 'password',
            'current_password' => 'OldPassword123!',
            'password' => 'NewSecure123!',
            'password_confirmation' => 'AnotherSecure123!',
        ])->assertSessionHasErrors('password');

        $this->put(route('citizen.profile.password'), [
            '_form' => 'password',
            'current_password' => 'OldPassword123!',
            'password' => 'NewSecure123!',
            'password_confirmation' => 'NewSecure123!',
        ])->assertRedirect(route('citizen.profile'))
            ->assertSessionHas('success');

        $this->assertFalse(Hash::check('OldPassword123!', $user->fresh()->password));
        $this->assertTrue(Hash::check('NewSecure123!', $user->fresh()->password));

        $this->post(route('logout'));
        \Illuminate\Support\Facades\Notification::fake();
        $this->post(route('login.store'), [
            'mode' => 'email',
            'identifier' => $user->email,
            'password' => 'OldPassword123!',
        ])->assertSessionHasErrors('password');
        $this->post(route('login.store'), [
            'mode' => 'email',
            'identifier' => $user->email,
            'password' => 'NewSecure123!',
        ])->assertRedirect(route('verification.otp.show'));
        $this->assertGuest();
        $this->assertSame($user->email, session('otp.to'));
    }

    public function test_admin_and_staff_can_change_password_without_changing_existing_profile_permissions(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.pwnedpasswords.com/range/*' => Http::response('')]);

        foreach (['admin', 'staff'] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'email' => $role.'-password@example.com',
                'password' => 'OldPassword123!',
                'two_factor_enabled' => false,
            ]);

            $this->actingAs($user)
                ->put(route('admin.profile.update'), [
                    '_form' => 'password',
                    'current_password' => 'WrongPassword123!',
                    'password' => 'NewSecure123!',
                    'password_confirmation' => 'NewSecure123!',
                ])->assertSessionHasErrors('current_password');

            $this->put(route('admin.profile.update'), [
                '_form' => 'password',
                'current_password' => 'OldPassword123!',
                'password' => 'NewSecure123!',
                'password_confirmation' => 'AnotherSecure123!',
            ])->assertSessionHasErrors('password');

            $this->put(route('admin.profile.update'), [
                '_form' => 'password',
                'current_password' => 'OldPassword123!',
                'password' => 'NewSecure123!',
                'password_confirmation' => 'NewSecure123!',
            ])->assertRedirect(route('admin.profile'))->assertSessionHas('success');

            $this->assertFalse(Hash::check('OldPassword123!', $user->fresh()->password));
            $this->assertTrue(Hash::check('NewSecure123!', $user->fresh()->password));

            $this->post(route('logout'));
            $this->post(route('login.store'), [
                'mode' => 'email',
                'identifier' => $user->email,
                'password' => 'OldPassword123!',
            ])->assertSessionHasErrors('password');
            $this->post(route('login.store'), [
                'mode' => 'email',
                'identifier' => $user->email,
                'password' => 'NewSecure123!',
            ])->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'));
        }
    }

    public function test_registration_form_only_requests_basic_account_details(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk()
            ->assertSee('name="name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="phone"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertDontSee('name="date_of_birth"', false)
            ->assertDontSee('name="civil_status"', false)
            ->assertDontSee('name="nationality"', false)
            ->assertDontSee('name="religion"', false)
            ->assertDontSee('name="house_number"', false)
            ->assertDontSee('name="street"', false)
            ->assertDontSee('name="barangay"', false)
            ->assertDontSee('name="city_municipality"', false)
            ->assertDontSee('name="province"', false)
            ->assertDontSee('name="zip_code"', false);
    }

    public function test_privacy_policy_discloses_collected_citizen_details(): void
    {
        $response = $this->get(route('privacy'));

        $response->assertOk()
            ->assertSee('Privacy Policy')
            ->assertSee('civil status')
            ->assertSee('house/lot/block number')
            ->assertSee('religion are optional');
    }

    public function test_terms_route_displays_terms_of_service(): void
    {
        $response = $this->get(route('terms'));

        $response->assertOk()
            ->assertSee('Terms of Service')
            ->assertSee('Acceptance of Terms');
    }

    public function test_email_verification_creates_a_separate_citizen_profile(): void
    {
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true], 200),
            'https://api.pwnedpasswords.com/range/*' => Http::response('', 200),
        ]);
        Notification::fake();
        config(['services.recaptcha.secret_key' => 'test-secret']);

        $this->post(route('register.store'), [
            'name' => 'Jordan Citizen',
            'email' => 'jordan@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'terms' => '1',
            'g-recaptcha-response' => 'valid-token',
        ])->assertRedirect(route('verification.otp.show'));

        $code = null;
        Notification::assertSentOnDemand(EmailVerificationOtp::class, function (
            EmailVerificationOtp $notification,
            array $channels,
            object $notifiable
        ) use (&$code): bool {
            foreach ($notification->toMail($notifiable)->introLines as $line) {
                if (preg_match('/^\d{6}$/', $line)) {
                    $code = $line;
                }
            }

            return $code !== null && in_array('mail', $channels, true);
        });

        $response = $this->post(route('verification.otp.verify'), ['otp' => $code]);

        $response->assertRedirect(route('citizen.dashboard'));
        $this->assertDatabaseHas('users', [
            'email' => 'jordan@example.com',
            'role' => 'citizen',
        ]);
        $this->assertNotNull(
            User::where('email', 'jordan@example.com')
                ->firstOrFail()
                ->email_verified_at
        );
        $citizen = User::where('email', 'jordan@example.com')->firstOrFail();
        $this->assertModelExists($citizen->citizenProfile);
        $this->assertNull($citizen->phone);
        $this->assertNull($citizen->citizenProfile->date_of_birth);
        $this->assertNull($citizen->citizenProfile->civil_status);
        $this->assertNull($citizen->citizenProfile->nationality);
        $this->assertNull($citizen->citizenProfile->address);
        $this->assertNull($citizen->citizenProfile->barangay);
    }

    public function test_registration_accepts_only_basic_details_until_email_verification(): void
    {
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true], 200),
            'https://api.pwnedpasswords.com/range/*' => Http::response('', 200),
        ]);
        Notification::fake();
        config(['services.recaptcha.secret_key' => 'test-secret']);

        $response = $this->post(route('register.store'), [
            'name' => 'Jordan Citizen',
            'email' => 'jordan@example.com',
            'phone' => '09171234567',
            'mode' => 'email',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'terms' => '1',
            'g-recaptcha-response' => 'valid-token',
        ]);

        $response->assertRedirect(route('verification.otp.show'));
        $response->assertSessionHas('otp.name', 'Jordan Citizen');
        $response->assertSessionHas('otp.to', 'jordan@example.com');
        $response->assertSessionHas('otp.payload.email', 'jordan@example.com');
        $this->assertNull(session('otp.payload.phone'));
        $response->assertSessionMissing('otp.payload.date_of_birth');
        $response->assertSessionMissing('otp.payload.civil_status');
        $this->assertDatabaseMissing('users', ['email' => 'jordan@example.com']);
    }

    public function test_private_storage_files_are_not_served_publicly(): void
    {
        $this->assertFalse(Route::has('storage.local'));
    }

    public function test_employee_can_log_in_with_employee_id(): void
    {
        $user = User::factory()->create([
            'name' => 'Taylor Staff',
            'email' => 'taylor@example.com',
            'password' => 'StrongPass123!',
            'role' => 'staff',
            'two_factor_enabled' => false,
        ]);

        EmployeeProfile::create([
            'user_id' => $user->id,
            'employee_id' => 'BSLCNPH-000123',
            'department' => 'Records',
            'position' => 'Clerk',
        ]);

        $response = $this->post(route('login.store'), [
            'identifier' => 'bslcnph-000123',
            'password' => 'StrongPass123!',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_created_staff_accounts_receive_an_employee_id(): void
    {
        Http::fake([
            'https://api.pwnedpasswords.com/range/*' => Http::response('', 200),
        ]);
        $employeeId = 'BSLCNPH-'.now()->year.'-0001';

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.users.employee-id-suggestion'))
            ->assertExactJson(['employeeId' => $employeeId]);

        $response = $this->post(route('admin.users.store'), [
            'name' => 'Morgan Employee',
            'email' => 'morgan@example.com',
            'role' => 'staff',
            'employee_id' => $employeeId,
            'employment_type' => 'full_time',
            'department' => 'Records',
            'position' => 'Clerk',
            'phone' => '09170000000',
            'office' => 'Barangay Hall',
            'date_hired' => '2024-01-15',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $employee = User::where('email', 'morgan@example.com')->firstOrFail();
        $this->assertSame('+639170000000', $employee->phone);
        $this->assertSame($employeeId, $employee->employeeProfile->employee_id);
        $this->assertSame('Records', $employee->employeeProfile->department);
        $this->assertSame('Barangay Hall', $employee->employeeProfile->office);
        $this->assertSame('2024-01-15', $employee->employeeProfile->date_hired->toDateString());
        $this->assertSame(config('permissions.staff_defaults'), $employee->permissions);
        foreach (array_keys(array_merge(...array_values(config('permissions.actions')))) as $action) {
            $this->assertFalse($employee->hasPermission($action), $action);
        }
    }

    public function test_admin_created_administrator_gets_employee_id(): void
    {
        Http::fake([
            'https://api.pwnedpasswords.com/range/*' => Http::response('', 200),
        ]);
        $employeeId = 'BSLCNPH-'.now()->year.'-0001';

        $signedInAdmin = User::factory()->create([
            'role' => 'admin',
        ]);

        $this->actingAs($signedInAdmin)
            ->getJson(route('admin.users.employee-id-suggestion'))
            ->assertExactJson(['employeeId' => $employeeId]);

        $response = $this->post(route('admin.users.store'), [
            'name' => 'Carlo Admin',
            'email' => 'carlo.admin@example.com',
            'role' => 'admin',
            'employee_id' => $employeeId,
            'employment_type' => 'full_time',
            'department' => 'Administration',
            'position' => 'Administrator',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $carloAdmin = User::where('email', 'carlo.admin@example.com')->firstOrFail();
        $this->assertSame('Carlo Admin', $carloAdmin->name);
        $this->assertSame($employeeId, $carloAdmin->employeeProfile->employee_id);
        $this->assertSame('admin', $carloAdmin->role);
    }

    public function test_citizen_cannot_turn_two_factor_on(): void
    {
        $user = User::factory()->create([
            'role' => 'citizen',
            'email_verified_at' => now(),
            'password' => 'Password123!',
            'two_factor_enabled' => false,
        ]);

        $this->actingAs($user)
            ->put(route('citizen.profile.two-factor'), [
                'two_factor_enabled' => 1,
                'current_password' => 'Password123!',
            ])
            ->assertSessionHasErrors('two_factor_enabled');

        $this->assertFalse($user->fresh()->two_factor_enabled);
        $this->assertTrue($user->fresh()->requiresTwoFactor());
    }

    public function test_staff_can_turn_two_factor_on(): void
    {
        $user = User::factory()->create([
            'role' => 'staff',
            'email_verified_at' => now(),
            'password' => 'Password123!',
            'two_factor_enabled' => false,
        ]);

        $this->actingAs($user)
            ->put(route('admin.profile.two-factor'), [
                'two_factor_enabled' => 1,
                'current_password' => 'Password123!',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->two_factor_enabled);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'two_factor.enabled',
            'subject_id' => (string) $user->id,
        ]);
    }

    public function test_admin_and_staff_can_enable_two_factor_but_keep_the_existing_disable_restriction(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'email' => $role.'-two-factor@example.com',
                'email_verified_at' => now(),
                'password' => 'Password123!',
                'two_factor_enabled' => false,
            ]);

            $this->actingAs($user)
                ->put(route('admin.profile.two-factor'), [
                    '_form' => 'two_factor',
                    'two_factor_enabled' => 1,
                    'current_password' => 'Password123!',
                ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertTrue($user->fresh()->two_factor_enabled);

            $this->put(route('admin.profile.two-factor'), [
                '_form' => 'two_factor',
                'two_factor_enabled' => 0,
                'current_password' => 'Password123!',
            ])->assertSessionHasErrors('two_factor_enabled');
            $this->assertTrue($user->fresh()->two_factor_enabled);
        }
    }

    public function test_citizen_cannot_turn_two_factor_off(): void
    {
        $user = User::factory()->create([
            'role' => 'citizen',
            'email_verified_at' => now(),
            'password' => 'Password123!',
            'two_factor_enabled' => true,
        ]);

        $this->actingAs($user)
            ->put(route('citizen.profile.two-factor'), [
                'two_factor_enabled' => 0,
                'current_password' => 'Password123!',
            ])
            ->assertSessionHasErrors('two_factor_enabled');

        $this->assertTrue($user->fresh()->two_factor_enabled);
        $this->assertTrue($user->fresh()->requiresTwoFactor());
    }

    public function test_toggle_requires_correct_password(): void
    {
        $user = User::factory()->create([
            'role' => 'citizen',
            'email_verified_at' => now(),
            'password' => 'Password123!',
            'two_factor_enabled' => false,
        ]);

        $this->actingAs($user)
            ->put(route('citizen.profile.two-factor'), [
                'two_factor_enabled' => 1,
                'current_password' => 'wrong',
            ])->assertSessionHasErrors('current_password');

        $this->assertFalse($user->fresh()->two_factor_enabled);
    }

    public function test_cannot_turn_on_without_a_verified_email_or_phone(): void
    {
        $user = User::factory()->create([
            'role' => 'citizen',
            'email_verified_at' => null,
            'phone_verified_at' => null,
            'password' => 'Password123!',
            'two_factor_enabled' => false,
        ]);

        $this->actingAs($user)
            ->put(route('citizen.profile.two-factor'), [
                'two_factor_enabled' => 1,
                'current_password' => 'Password123!',
            ])->assertSessionHasErrors('two_factor_enabled');

        $this->assertFalse($user->fresh()->two_factor_enabled);
    }
}
