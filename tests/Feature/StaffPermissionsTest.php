<?php

namespace Tests\Feature;

use App\Models\IdentityVerification;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StaffPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $permissions = []): User
    {
        return User::factory()->create([
            'role' => 'staff',
            'permissions' => $permissions,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_dashboard_is_open_to_every_staff_member(): void
    {
        $this->actingAs($this->staff())
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    public function test_recent_permit_requests_require_review_permission_on_the_dashboard(): void
    {
        $resident = User::factory()->create(['role' => 'citizen', 'name' => 'Marisol Reyes']);
        $permit = ServiceRequest::factory()->for($resident, 'user')->create(['applicant_name' => 'Sample Applicant']);
        $retrieved = 'eloquent.retrieved: '.ServiceRequest::class;
        Event::fake([$retrieved]);

        $this->actingAs($this->staff(['reports.view']))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Recent Permit Requests')
            ->assertDontSee($resident->name)
            ->assertDontSee($permit->reference_number);

        $this->get(route('admin.dashboard.sections.recent'))->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');
        Event::assertNotDispatched($retrieved);

        $this->actingAs($this->staff(['permits.review']))
            ->get(route('admin.dashboard', ['full' => 1]))
            ->assertOk()
            ->assertSeeTextInOrder(['Recent Permit Requests', $permit->reference_number, $permit->serviceTitle()])
            ->assertSee(route('admin.permits.show', $permit), false)
            ->assertDontSeeText($resident->name)
            ->assertDontSeeText($permit->applicant_name);
    }

    public function test_staff_pages_need_their_permission(): void
    {
        $pages = [
            'admin.audit-logs.index' => 'audit.view',
            'admin.blockchain-ledger.index' => 'blockchain.view',
            'admin.document-authentication.index' => 'documents.authenticate',
            'admin.permits.index' => 'permits.review',
            'admin.reports.index' => 'reports.view',
            'admin.contact-messages.index' => 'tickets.reply',
        ];

        foreach ($pages as $route => $permission) {
            $this->actingAs($this->staff())->get(route($route))->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');
            $this->actingAs($this->staff([$permission]))->get(route($route))->assertOk();
        }
    }

    public function test_users_view_grants_staff_access(): void
    {
        $staffWithEverything = $this->staff(array_keys(config('permissions.list')));

        $this->actingAs($staffWithEverything)
            ->get(route('admin.users.index'))
            ->assertOk();
    }

    public function test_users_view_only_does_not_render_user_action_forms(): void
    {
        $staff = $this->staff(['users.view']);

        $this->actingAs($staff)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('id="editUserForm"', false)
            ->assertDontSee('id="userStatusForm"', false)
            ->assertDontSee('id="permissionsForm"', false)
            ->assertDontSee('action="'.route('admin.users.store').'"', false);
    }

    public function test_admin_can_update_staff_permissions(): void
    {
        $staff = $this->staff();

        $this->actingAs($this->admin())
            ->put(route('admin.users.permissions.update', $staff), ['permissions' => ['reports.view']])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame(['reports.view'], $staff->fresh()->permissions);
    }

    public function test_admin_has_full_access_to_every_configured_module_and_action(): void
    {
        $admin = $this->admin();
        $permissions = array_merge(
            array_keys(config('permissions.list')),
            ...array_map('array_keys', array_values(config('permissions.actions')))
        );

        foreach ($permissions as $permission) {
            $this->assertTrue($admin->hasPermission($permission), $permission);
        }
    }

    public function test_existing_module_grants_do_not_imply_new_action_permissions(): void
    {
        $staff = $this->staff(array_keys(config('permissions.list')));

        foreach (array_keys(array_merge(...array_values(config('permissions.actions')))) as $action) {
            $this->assertFalse($staff->hasPermission($action), $action);
        }
    }

    public function test_permission_actions_cannot_be_saved_without_their_parent_view_grant(): void
    {
        $manager = $this->staff(['users.view', 'users.manage-permissions', 'permits.review', 'permits.approve']);
        $target = $this->staff(['tickets.reply']);
        $actionWithoutView = $this->staff(['permits.approve']);
        $this->assertFalse($actionWithoutView->hasPermission('permits.approve'));
        $permit = ServiceRequest::factory()->create();
        $this->actingAs($actionWithoutView)
            ->postJson(route('admin.permits.approve', $permit), ['expires_at' => now()->addMonth()->toDateString()])
            ->assertForbidden();

        $this->actingAs($manager)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.permissions.update', $target), [
                'permissions' => ['permits.approve'],
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrorsIn('updatePermissions', 'permissions');

        $this->assertSame(['tickets.reply'], $target->fresh()->permissions);
    }

    public function test_unknown_permissions_are_rejected(): void
    {
        $staff = $this->staff(['reports.view']);

        $this->actingAs($this->admin())
            ->put(route('admin.users.permissions.update', $staff), ['permissions' => ['everything']])
            ->assertSessionHasErrorsIn('updatePermissions', 'permissions.0');

        $this->assertSame(['reports.view'], $staff->fresh()->permissions);
    }

    public function test_staff_cannot_change_their_own_permissions(): void
    {
        $staff = $this->staff(['users.view', 'users.manage-permissions']);

        $this->actingAs($staff)
            ->put(route('admin.users.permissions.update', $staff), [
                'permissions' => array_keys(config('permissions.list')),
            ])
            ->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');

        $this->assertSame(['users.view', 'users.manage-permissions'], $staff->fresh()->permissions);
    }

    public function test_view_alone_cannot_perform_actions_or_pause_the_contract(): void
    {
        $actor = $this->staff(['users.view', 'identity.review', 'permits.review', 'contracts.view']);
        $target = $this->staff();
        $permit = ServiceRequest::factory()->create();
        $identity = IdentityVerification::factory()->create();
        $this->actingAs($actor);
        foreach (['approve', 'reject', 'reissue', 'resubmission', 'print'] as $action) {
            $this->postJson(route('admin.permits.'.$action, $permit))->assertForbidden();
        }
        foreach (['approve', 'resubmission'] as $action) {
            $this->postJson(route('admin.identity-verification.'.$action, $identity))->assertForbidden();
        }
        $this->patchJson(route('admin.permits.print-limit.update', $permit), ['print_limit' => 3])->assertForbidden();
        $this->postJson(route('admin.users.store'))->assertForbidden();
        $this->putJson(route('admin.users.update', $target), [])->assertForbidden();
        $this->patchJson(route('admin.users.status', $target), ['status' => 'suspended'])->assertForbidden();
        $this->putJson(route('admin.users.permissions.update', $target), ['permissions' => []])->assertForbidden();
        $this->postJson(route('admin.smart-contracts.pause'))->assertForbidden();
    }

    public function test_selected_user_actions_allow_create_update_and_status_change(): void
    {
        Http::fake([
            'https://api.pwnedpasswords.com/range/*' => Http::response('', 200),
        ]);
        $staff = $this->staff(['users.view', 'users.add', 'users.update', 'users.change-status', 'permits.review']);
        $this->actingAs($staff);

        $this->post(route('admin.users.store'), [
            'name' => 'Created Staff Member',
            'email' => 'created-staff@example.com',
            'role' => 'staff',
            'employee_id' => 'BSLCNPH-'.now()->year.'-0901',
            'employment_type' => 'full_time',
            'department' => 'Records',
            'position' => 'Clerk',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertRedirect(route('admin.users.index'));

        $createdStaff = User::where('email', 'created-staff@example.com')->firstOrFail();
        $this->assertSame(['permits.review'], $createdStaff->permissions);
        $this->assertFalse($createdStaff->hasPermission('permits.approve'));

        $this->from(route('admin.users.index'))->post(route('admin.users.store'), [
            'name' => 'Created Citizen',
            'email' => 'created-citizen@example.com',
            'role' => 'citizen',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'created-citizen@example.com']);

        $citizen = User::factory()->create(['role' => 'citizen']);
        $this->put(route('admin.users.update', $citizen), [
            'name' => 'Updated Citizen',
            'email' => $citizen->email,
            'role' => 'citizen',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();
        $this->patch(route('admin.users.status', $citizen), ['status' => 'suspended'])
            ->assertRedirect(route('admin.users.index'));

        $citizen->refresh();
        $this->assertSame('Updated Citizen', $citizen->name);
        $this->assertSame('citizen', $citizen->role);
        $this->assertSame('suspended', $citizen->status);
    }

    public function test_opening_pending_permit_review_does_not_change_application_or_ticket_history(): void
    {
        $staff = $this->staff(['permits.review']);
        $owner = User::factory()->create(['role' => 'citizen']);
        $processor = $this->staff();
        $timestamp = '2026-01-15 10:30:00';
        $application = ServiceRequest::factory()->for($owner, 'user')->create([
            'status' => ServiceRequest::PENDING,
            'processed_by' => $processor->id,
            'processed_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $ticket = $application->ticket()->create(['user_id' => $owner->id]);
        $ticket->messages()->create([
            'user_id' => $owner->id,
            'body' => 'Existing ticket history.',
        ]);
        $applicationBefore = (array) DB::table('service_requests')
            ->where('id', $application->id)
            ->first(['status', 'processed_by', 'processed_at', 'created_at', 'updated_at']);
        $ticketBefore = (array) DB::table('tickets')
            ->where('id', $ticket->id)
            ->first(['status', 'updated_at']);
        $historyBefore = DB::table('ticket_messages')
            ->where('ticket_id', $ticket->id)
            ->orderBy('id')
            ->get(['id', 'user_id', 'body', 'is_system', 'created_at'])
            ->map(fn (object $message): array => (array) $message)
            ->toArray();

        $this->actingAs($staff)
            ->get(route('admin.permits.show', $application))
            ->assertOk()
            ->assertDontSee('Approve')
            ->assertDontSee('Reject')
            ->assertDontSee('Request Resubmission')
            ->assertDontSee('Update application')
            ->assertDontSee('Print official permit');

        $this->assertSame($applicationBefore, (array) DB::table('service_requests')
            ->where('id', $application->id)
            ->first(['status', 'processed_by', 'processed_at', 'created_at', 'updated_at']));
        $this->assertSame($ticketBefore, (array) DB::table('tickets')
            ->where('id', $ticket->id)
            ->first(['status', 'updated_at']));
        $this->assertSame($historyBefore, DB::table('ticket_messages')
            ->where('ticket_id', $ticket->id)
            ->orderBy('id')
            ->get(['id', 'user_id', 'body', 'is_system', 'created_at'])
            ->map(fn (object $message): array => (array) $message)
            ->toArray());
    }

    public function test_permit_view_only_staff_do_not_render_approved_document_actions(): void
    {
        $staff = $this->staff(['permits.review']);
        $application = ServiceRequest::factory()->create(['status' => ServiceRequest::APPROVED]);
        IssuedDocument::factory()->for($application)->create([
            'expires_at' => now()->addYear(),
            'qr_code_generated_at' => now(),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.permits.show', $application))
            ->assertOk()
            ->assertDontSee('Print official permit')
            ->assertDontSee('Update Print Allowance')
            ->assertDontSee('id="reissue-dialog"', false)
            ->assertDontSee('action="'.route('admin.permits.reissue', $application).'"', false)
            ->assertDontSee('action="'.route('admin.permits.print-limit.update', $application).'"', false);
    }

    public function test_delegation_requires_possession_and_view(): void
    {
        $manager = $this->staff(['users.view', 'users.manage-permissions', 'permits.review', 'permits.approve']);
        $target = $this->staff(['tickets.reply']);
        $url = route('admin.users.permissions.update', $target);
        $this->actingAs($manager)->putJson($url, ['permissions' => ['permits.reject']])->assertForbidden();
        $this->put($url, ['permissions' => ['permits.review', 'permits.approve']])->assertRedirect();
        $this->assertTrue($target->fresh()->hasPermission('permits.approve'));
        $this->put($url, ['permissions' => []])->assertRedirect();
        $this->assertSame(['tickets.reply'], $target->fresh()->permissions);
    }

    public function test_permissions_screen_groups_actions_and_never_lists_contract_pause(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Add user')
            ->assertSee('Manage permissions')
            ->assertSee('Request resubmission')
            ->assertSee('Change permit print limit')
            ->assertSee('data-parent="permits.review"', false)
            ->assertDontSee('contracts.pause', false)
            ->assertDontSee('Identity Update');
    }

    public function test_staff_account_update_cannot_promote_a_user_or_change_another_staff_credentials(): void
    {
        $manager = $this->staff(['users.view', 'users.update']);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $target = $this->staff(['permits.review']);
        $target->employeeProfile()->create([
            'employee_id' => 'BSLCNPH-'.now()->year.'-0998',
            'employment_type' => 'full_time',
            'department' => 'Records',
            'position' => 'Clerk',
        ]);

        $this->actingAs($manager)
            ->put(route('admin.users.update', $citizen), [
                'name' => $citizen->name,
                'email' => $citizen->email,
                'role' => 'staff',
                'employee_id' => 'BSLCNPH-2026-0999',
                'employment_type' => 'full_time',
                'department' => 'Records',
                'position' => 'Clerk',
            ])
            ->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');

        $this->put(route('admin.users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => 'staff',
            'employment_type' => 'full_time',
            'department' => 'Records',
            'position' => 'Clerk',
            'password' => 'ChangedPass123!',
            'password_confirmation' => 'ChangedPass123!',
            'permissions' => array_keys(config('permissions.list')),
        ])->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');

        $this->put(route('admin.users.update', $target), [
            'name' => 'Updated Staff Name',
            'email' => $target->email,
            'role' => 'staff',
            'employment_type' => 'full_time',
            'department' => 'Records',
            'position' => 'Clerk',
            'permissions' => array_keys(config('permissions.list')),
        ])->assertRedirect(route('admin.users.index'));

        $this->post(route('admin.users.store'), ['role' => 'admin'])->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');

        $this->assertSame('citizen', $citizen->fresh()->role);
        $this->assertSame(['permits.review'], $target->fresh()->permissions);
    }

    public function test_permissions_page_is_only_for_staff_accounts(): void
    {
        $admin = $this->admin();
        $staff = $this->staff();

        $this->actingAs($admin)
            ->get(route('admin.users.permissions', $admin))
            ->assertRedirect()->assertSessionHas('error_warning.title', 'Page not found');

        $this->actingAs($admin)
            ->get(route('admin.users.permissions', $staff))
            ->assertRedirect(route('admin.users.index'));
    }
}
