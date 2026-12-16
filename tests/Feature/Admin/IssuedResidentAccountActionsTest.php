<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\CitizenProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class IssuedResidentAccountActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_issued_resident_has_three_actions_and_can_be_edited_without_contact_details(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $editor = User::factory()->create([
            'role' => 'staff', 'permissions' => ['users.view', 'users.update', 'users.change-status'],
        ]);
        $resident = $this->issuedResident($admin);
        $account = $resident->user;
        $directory = route('admin.users.index', ['users_tab' => 'citizens']);
        $update = route('admin.users.update', $account);

        $this->actingAs($editor)->get(route('admin.users.sections.table', ['users_tab' => 'citizens']))
            ->assertOk()->assertSee($resident->resident_number)
            ->assertSee("openDirectoryModal('account-{$account->id}')", false)
            ->assertSee("openEditUserModal({$account->id})", false)
            ->assertSee('aria-label="Change Status"', false)
            ->assertSee("openUserStatusModal({$account->id})", false);
        $this->get($directory)->assertOk()->assertSee('id="editUserModal"', false)
            ->assertSee('id="editUser_employeeId" name="display_employee_id" type="text"', false)
            ->assertSee('id="editUser_residentId" name="display_resident_id" type="text"', false)
            ->assertSee('id="userStatusModal"', false);

        $this->from($directory)->put($update, ['name' => 'Edited resident', 'role' => 'citizen'])
            ->assertRedirect(route('admin.users.index'));
        $this->assertSame('Edited resident', $resident->fresh()->full_name);
        $this->assertSame('Edited resident', $account->fresh()->name);
        $this->assertNull($account->fresh()->email);
        $this->assertNull($account->fresh()->phone);
        $this->assertSame($resident->resident_number, $resident->fresh()->resident_number);
        $this->assertSame($account->password, $account->fresh()->password);
        $this->assertSame('active', $account->fresh()->status);

        $this->from($directory)->put($update, [
            'name' => 'Edited resident',
            'role' => 'citizen',
            'email' => 'contact@example.test',
            'phone' => '09171234567',
        ])->assertRedirect(route('admin.users.index'));
        $this->assertSame('contact@example.test', $resident->fresh()->contact_email);
        $this->assertSame('+639171234567', $resident->fresh()->contact_phone);
        $this->assertNull($account->fresh()->email);
        $this->assertNull($account->fresh()->phone);
        $event = AuditLog::query()->forSubject($resident)->where('action', 'citizen_profiles.updated')->latest('id')->firstOrFail();
        $this->assertSame('[redacted]', $event->new_values['contact_phone']);
    }

    public function test_issued_resident_edit_recovers_validation_errors_and_keeps_the_issued_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = $this->issuedResident($admin)->user;
        $directory = route('admin.users.index', ['users_tab' => 'citizens']);
        $result = $this->actingAs($admin)->from($directory)->put(route('admin.users.update', $account), [
            'edit_user_id' => $admin->id,
            'name' => 'Keep this field',
            'role' => 'citizen',
            'email' => 'invalid email',
            'password' => 'Replacement#123',
        ])->assertRedirect($directory)->assertSessionHasErrorsIn('updateUser', ['email', 'password'])
            ->assertSessionHasInput('name', 'Keep this field')->assertSessionHasInput('edit_user_id', $account->id);

        $cookie = config('session.cookie');
        $this->withCookie($cookie, $result->getCookie($cookie)->getValue())->get($directory)
            ->assertOk()->assertViewHasAll(['reopenId' => $account->id, 'fullPage' => true])
            ->assertSee("openEditUserModal({$account->id}, true);");
        $this->assertSame($account->password, $account->fresh()->password);
    }

    public function test_status_popup_uses_existing_values_permissions_and_login_block(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        // An existing login identifier exercises the current password login before Resident ID sign-in is added.
        $account = $this->issuedResident($admin, ['email' => 'issued@example.test', 'two_factor_enabled' => false])->user;
        $viewer = User::factory()->create(['role' => 'staff', 'permissions' => ['users.view']]);
        $directory = route('admin.users.index', ['users_tab' => 'citizens']);
        $statusUrl = route('admin.users.status', $account);
        $this->actingAs($viewer)->get(route('admin.users.sections.table', ['users_tab' => 'citizens']))
            ->assertOk()->assertDontSee('aria-label="Edit"', false)->assertDontSee('aria-label="Change Status"', false);
        $this->patch($statusUrl, ['status' => 'suspended'])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->put(route('admin.users.update', $account), [])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');

        $invalid = $this->actingAs($admin)->from($directory)->patch($statusUrl, ['status_user_id' => $admin->id, 'status' => 'deleted'])
            ->assertRedirect($directory)->assertSessionHasErrorsIn('updateUserStatus', 'status')
            ->assertSessionHasInput('status_user_id', $account->id);
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $invalid->getCookie($cookie)->getValue())->get($directory)
            ->assertOk()->assertViewHasAll(['statusReopenId' => $account->id, 'fullPage' => true])
            ->assertSee("openUserStatusModal({$account->id}, true);");

        foreach (['inactive', 'suspended'] as $status) {
            $this->actingAs($admin)->patch($statusUrl, ['status' => $status])->assertRedirect(route('admin.users.index'));
            $this->assertSame($status, $account->fresh()->status);
            Auth::guard('web')->logout();
            $this->post(route('login.store'), ['identifier' => $account->email, 'password' => 'password'])
                ->assertSessionHasErrors(['identifier' => "This account is {$status}. Please contact the barangay office."]);
            $this->assertGuest();
        }

        $this->actingAs($account->fresh())->get(route('citizen.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs($admin)->patch($statusUrl, ['status' => 'active'])->assertRedirect(route('admin.users.index'));
        $this->assertSame('active', $account->fresh()->status);
        \Illuminate\Support\Facades\Notification::fake();
        Auth::guard('web')->logout();
        $this->post(route('login.store'), ['identifier' => $account->email, 'password' => 'password'])
            ->assertRedirect(route('verification.otp.show'));
        $this->assertGuest();
        $this->assertSame($account->email, session('otp.to'));
    }

    public function test_admin_cannot_suspend_or_deactivate_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (['inactive', 'suspended'] as $status) {
            $this->actingAs($admin)->patch(route('admin.users.status', $admin), ['status' => $status])
                ->assertSessionHasErrorsIn('updateUserStatus', 'status');
            $this->assertSame('active', $admin->fresh()->status);
        }
    }

    private function issuedResident(User $registrar, array $accountAttributes = []): CitizenProfile
    {
        $account = User::factory()->create($accountAttributes + [
            'role' => 'citizen',
            'email' => null,
            'phone' => null,
            'barangay_credentials_issued_at' => now('UTC'),
        ]);

        return $account->citizenProfile()->create([
            'full_name' => 'Issued account resident',
            'date_of_birth' => '1990-04-12',
            'registered_by' => $registrar->id,
        ]);
    }
}
