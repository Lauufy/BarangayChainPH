<?php

namespace Tests\Feature\Admin;

use App\Exports\UsersExport;
use App\Models\CitizenProfile;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_history_is_scoped_filtered_and_paginated(): void
    {
        $midnight = \Carbon\CarbonImmutable::parse('2026-01-02', 'Asia/Manila')->setTimezone(config('app.timezone'));
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'citizen']);
        $url = route('admin.users.history', 'account-'.$user->id);
        $this->actingAs($admin)->getJson($url)->assertOk()->assertSee('No requests yet');
        ServiceRequest::factory()->create(['reference_number' => 'OTHER-ACCOUNT']);
        ServiceRequest::factory()->for($user)->count(5)->create(['created_at' => $midnight->subSecond()]);
        $latest = ServiceRequest::factory()->for($user)->create([
            'created_at' => $midnight, 'status' => 'approved', 'request_type' => 'reissue',
        ]);
        IssuedDocument::factory()->for($latest)->create(['expires_at' => $midnight->addMonths(13), 'revoked_at' => null]);
        $history = $this->getJson($url)->assertOk()->assertSee('Page 1 of 2')->assertDontSee('Feb 2, 2027')
            ->assertSee('Reissue')->assertDontSee('OTHER-ACCOUNT');
        $preview = route('admin.permits.show', $latest);
        $this->assertStringContainsString('href="'.$preview.'"', $history->json('html'));
        $this->get($preview)->assertOk()->assertSee('Request type')->assertSee('Reissue')
            ->assertSee('Date issued')->assertSee('Expiry date')->assertSee('Feb 2, 2027');
        $this->getJson($url.'?page=2')->assertDontSee($latest->reference_number);
        $this->getJson($url.'?sort=oldest')->assertDontSee($latest->reference_number);
        $this->getJson($url.'?from=2026-01-02&to=2026-01-02')->assertSee($latest->reference_number)->assertDontSee('Pending');
        $this->getJson($url.'?status=rejected')->assertSee('No matching requests');
        $this->getJson($url.'?status=invalid&from=bad')->assertUnprocessable()->assertJsonValidationErrors(['from', 'status']);
        $this->getJson(route('admin.users.history', 'account-'.$admin->id))->assertNotFound();
        $this->get(route('admin.users.index', ['full' => 1]))->assertOk()->assertSee('Request History')->assertDontSee($latest->reference_number);
    }

    public function test_request_history_permissions_and_walk_in_ownership(): void
    {
        $resident = CitizenProfile::create(['full_name' => 'Walk In']);
        $url = route('admin.users.history', 'resident-'.$resident->id);
        $walkIn = ServiceRequest::factory()->create([
            'user_id' => null, 'citizen_profile_id' => $resident->id, 'submission_channel' => 'walk_in',
        ]);
        $other = ServiceRequest::factory()->create(['citizen_profile_id' => $resident->id]);
        foreach (['users.view', 'permits.review', 'residents.view'] as $missing) {
            $permissions = array_values(array_diff(['users.view', 'permits.review', 'residents.view'], [$missing]));
            $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => $permissions]))
                ->getJson($url)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))->getJson($url)
            ->assertOk()->assertSee($walkIn->reference_number)->assertDontSee($other->reference_number);
    }

    private const BLOCKED_DELETE_MESSAGE = 'This user has issued permits and cannot be deleted. Issued permits must be preserved for QR verification and blockchain records.';

    public function test_total_citizens_counts_all_citizen_accounts_and_current_accountless_residents_once(): void
    {
        config(['app.timezone' => 'UTC']);
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'staff']);
        $active = User::factory()->create(['role' => 'citizen', 'status' => 'active', 'created_at' => '2026-12-02 16:05:00']);
        User::factory()->create(['role' => 'citizen', 'status' => 'inactive', 'created_at' => '2026-12-01 08:00:00']);
        User::factory()->create(['role' => 'citizen', 'status' => 'suspended', 'created_at' => '2026-12-01 09:00:00']);
        $active->citizenProfile()->create(['full_name' => 'Linked resident']);
        $verified = CitizenProfile::create(['full_name' => 'Verified without credentials']);
        $verified->identityVerifications()->create(['status' => 'verified', 'verification_method' => 'in_person']);
        $archived = CitizenProfile::create(['full_name' => 'Superseded profile']);
        $archived->forceFill(['superseded_by_profile_id' => $verified->id])->save();

        $this->actingAs($admin)->get(route('admin.users.sections.stats'))
            ->assertOk()->assertSeeInOrder(['Total Citizen', 'Last created Dec 03, 2026', 'Registered Accounts', 'Employee'])
            ->assertViewHas('counts', fn (array $counts) => $counts['total'] === 5 && $counts['citizen'] === 4);

        CitizenProfile::create(['full_name' => 'Resident without an account']);

        $this->get(route('admin.users.index', ['full' => 1, 'users_status' => 'active']))
            ->assertOk()->assertSee('Total Citizen')
            ->assertViewHas('statsData', fn (array $stats) => $stats['counts']['citizen'] === 5);

        $viewer = User::factory()->create(['role' => 'staff', 'permissions' => ['users.view']]);
        $this->actingAs($viewer)->get(route('admin.users.sections.stats'))
            ->assertOk()->assertViewHas('counts', fn (array $counts) => $counts['citizen'] === 3);
    }

    public function test_user_with_issued_permits_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $serviceRequest = ServiceRequest::factory()
            ->for($citizen)
            ->create(['status' => ServiceRequest::APPROVED]);
        $issuedDocument = IssuedDocument::factory()->for($serviceRequest)->create();

        $this->actingAs($admin)
            ->followingRedirects()
            ->delete(route('admin.users.destroy', $citizen))
            ->assertOk()
            ->assertSee("showToast('error',", false)
            ->assertSee(self::BLOCKED_DELETE_MESSAGE, false)
            ->assertDontSee('User deleted successfully.', false);

        $this->assertDatabaseHas('users', ['id' => $citizen->id]);
        $this->assertDatabaseHas('service_requests', ['id' => $serviceRequest->id]);
        $this->assertDatabaseHas('issued_documents', ['id' => $issuedDocument->id]);
    }

    public function test_user_with_requests_without_issued_permits_can_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $serviceRequest = ServiceRequest::factory()->for($citizen)->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $citizen))
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'User deleted successfully.');

        $this->assertDatabaseMissing('users', ['id' => $citizen->id]);
        $this->assertDatabaseMissing('service_requests', ['id' => $serviceRequest->id]);
    }

    public function test_successful_delete_shows_the_success_toast(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen']);

        $this->actingAs($admin)
            ->followingRedirects()
            ->delete(route('admin.users.destroy', $citizen))
            ->assertOk()
            ->assertSee("showToast('success',", false)
            ->assertSee('User deleted successfully.', false);

        $this->assertDatabaseMissing('users', ['id' => $citizen->id]);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->followingRedirects()
            ->delete(route('admin.users.destroy', $admin))
            ->assertOk()
            ->assertSee("showToast('error',", false)
            ->assertSee('You cannot delete your own account.', false);

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_staff_cannot_delete_users(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $citizen = User::factory()->create(['role' => 'citizen']);

        $this->actingAs($staff)
            ->delete(route('admin.users.destroy', $citizen));

        $this->assertDatabaseHas('users', ['id' => $citizen->id]);
    }

    public function test_user_actions_offer_status_management_without_delete(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $citizen = User::factory()->create(['role' => 'citizen', 'name' => 'Alex Rivera']);

        $shell = $this->actingAs($admin)
            ->get(route('admin.users.index'));
        $shell->assertOk()
            ->assertSee('id="userStatusModal"', false)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSee('value="active"', false)
            ->assertSee('value="inactive"', false)
            ->assertSee('value="suspended"', false)
            ->assertDontSee('Delete user?', false)
            ->assertDontSee('id="editUser_status"', false);

        $this->actingAs($admin)
            ->get(route('admin.users.sections.table'))
            ->assertOk()
            ->assertSee('onclick="openUserStatusModal('.$citizen->id.')"', false);
    }

    public function test_users_index_renders_each_tab_and_supplies_records_for_the_modals(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);
        $citizen = User::factory()->create(['role' => 'citizen']);

        $allResponse = $this->actingAs($admin)->get(route('admin.users.index'));
        $allResponse->assertOk()
            ->assertSee('id="viewUserModal"', false)
            ->assertSee('id="editUserModal"', false)
            ->assertDontSee('Open full resident profile')
            ->assertSee('id="viewResidentIssueSignInBtn"', false)
            ->assertSee('Issue Sign-In Details');

        $table = $this->actingAs($admin)->get(route('admin.users.sections.table'));
        $table->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->getPageName() === 'all_page')
            ->assertViewHas('userRecords', fn (Collection $records): bool => $records->has($staff->id)
                && $records->has($citizen->id));

        $this->get(route('admin.users.sections.table', ['users_tab' => 'employees']))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->getPageName() === 'staff_page');

        $this->get(route('admin.users.sections.table', ['users_tab' => 'citizens']))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->getPageName() === 'citizen_page');
    }

    public function test_directory_tabs_combine_citizen_accounts_with_unlinked_residents_without_duplicates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['role' => 'staff', 'name' => 'Employee Example']);
        $employee->employeeProfile()->create([
            'employee_id' => 'BSLCNPH-TEST-0001',
            'department' => 'Administration',
            'position' => 'Clerk',
        ]);
        $citizen = User::factory()->create(['role' => 'citizen', 'name' => 'Linked Citizen']);
        $profile = $citizen->citizenProfile()->create([
            'full_name' => 'Linked Citizen',
            'date_of_birth' => '1990-04-12',
            'barangay' => 'San Luis',
        ]);
        $resident = CitizenProfile::query()->create([
            'full_name' => 'Accountless Resident',
            'date_of_birth' => '1988-05-10',
            'barangay' => 'San Luis',
        ]);

        $this->actingAs($admin)->get(route('admin.users.sections.table', ['users_tab' => 'all']))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->total() === 4)
            ->assertViewHas('rows', fn (Collection $rows): bool => $rows->contains(fn ($row): bool => $row->account?->is($citizen)
                && $row->id === $profile->resident_number)
                && $rows->contains(fn ($row): bool => $row->account?->is($employee)
                    && $row->id === 'BSLCNPH-TEST-0001'))
            ->assertViewHas('directoryRecords', fn (Collection $records): bool => $records->get('resident-'.$resident->id)['resident_number'] === $resident->resident_number
                && $records->get('account-'.$citizen->id)['resident_number'] === $profile->resident_number)
            ->assertSee('Accountless Resident')
            ->assertSee($resident->resident_number)
            ->assertSee('data-table-search-value="'.strtolower($resident->resident_number).' accountless resident"', false)
            ->assertSee('data-table-search-value="bslcnph-test-0001 employee example"', false)
            ->assertSee('tbl-stacked', false)
            ->assertDontSee('data-label="ID"', false)
            ->assertSee('No online account')
            ->assertSee('No email address')
            ->assertDontSee('Identity:')
            ->assertSee('Linked Citizen')
            ->assertSee('data-label="Role"', false)
            ->assertViewHas('rows', fn (Collection $rows): bool => $rows->where('role', 'Citizen')->count() === 2)
            ->assertSee('aria-label="View"', false)
            ->assertSee("openDirectoryModal('resident-{$resident->id}')", false)
            ->assertSee('Account Status')
            ->assertSee('Date Created');

        $this->get(route('admin.users.sections.table', ['users_tab' => 'citizens']))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->total() === 2)
            ->assertViewHas('rows', fn (Collection $rows): bool => $rows->every(fn ($row): bool => $row->role === 'Citizen'))
            ->assertSee('Linked Citizen')
            ->assertSee('Accountless Resident');

        $this->get(route('admin.users.sections.table', ['users_tab' => 'employees']))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->total() === 1)
            ->assertSee('Employee Example');

        $this->assertSame($citizen->id, $profile->user_id);
    }

    public function test_directory_filters_by_manila_creation_date_across_pages(): void
    {
        config(['app.timezone' => 'UTC']);
        $admin = User::factory()->create(['role' => 'admin']);
        $sameDay = ['created_at' => '2026-02-18 12:00:00'];
        $matches = User::factory()->count(6)->sequence(fn (Sequence $row): array => [
            'name' => 'Filter match '.$row->index,
            'created_at' => sprintf('2026-02-17 16:00:%02d', $row->index),
        ])->create(['role' => 'citizen', 'status' => 'suspended']);
        User::factory()->create(['role' => 'citizen', 'status' => 'suspended', 'name' => 'Filter match previous day', 'created_at' => '2026-02-17 15:59:59']);
        User::factory()->create(['role' => 'citizen', 'status' => 'suspended', 'name' => 'Filter match next day', 'created_at' => '2026-02-18 16:00:00']);
        User::factory()->create(['created_at' => '2026-02-17 16:00:03', 'role' => 'citizen', 'status' => 'suspended', 'name' => 'Other account']);
        User::factory()->create($sameDay + ['role' => 'citizen', 'status' => 'active', 'name' => 'Filter match active']);
        User::factory()->create($sameDay + ['role' => 'staff', 'status' => 'suspended', 'name' => 'Filter match employee']);
        $resident = CitizenProfile::query()->create(['full_name' => 'Accountless date example', 'date_of_birth' => '1990-04-12', 'barangay' => 'San Luis']);
        $resident->forceFill($sameDay)->save();

        $query = [
            'users_tab' => 'citizens', 'users_status' => 'suspended',
            'search' => 'FILTER MATCH', 'from' => '2026-02-18', 'to' => '2026-02-18', 'sort' => 'oldest', 'per_page' => 5,
        ];

        $page = $this->actingAs($admin)->get(route('admin.users.sections.table', $query))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->total() === 6)
            ->assertViewHas('rows', fn (Collection $rows): bool => $rows->first()->account->is($matches[0]))
            ->assertDontSee('Other account')
            ->assertSee('aria-current="true"', false)
            ->assertSee('type="date" name="from" value="2026-02-18"', false)
            ->assertSee('value="oldest" selected', false);

        $next = $page->viewData('paginator')->nextPageUrl();
        $this->assertStringStartsWith(route('admin.users.index').'?', $next);
        $this->assertStringContainsString('search=FILTER', $next);
        $this->assertStringContainsString('from=2026-02-18', $next);
        $this->assertStringContainsString('to=2026-02-18', $next);
        $this->assertStringContainsString('sort=oldest', $next);
        $this->get($next)->assertOk()->assertSee('citizen_page=2');
        $this->get(route('admin.users.sections.table', $query + ['citizen_page' => 2]))
            ->assertOk()
            ->assertViewHas('rows', fn (Collection $rows): bool => $rows->last()->account->is($matches[5]));

        unset($query['from'], $query['to']);
        $this->get(route('admin.users.sections.table', $query))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->total() === 8);

        $this->getJson(route('admin.users.sections.table', ['from' => '2026-02-19', 'to' => '2026-02-18']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->get(route('admin.users.sections.table', ['users_date' => '2026-02-18']))
            ->assertOk()
            ->assertViewHas('rows', fn (Collection $rows): bool => $rows->contains(fn ($row): bool => $row->resident?->is($resident) === true));

        $this->getJson(route('admin.users.sections.table', ['users_date' => '2026-02-30']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('users_date');
    }

    public function test_users_full_page_fallback_renders_sections_and_preserves_fallback_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(11)->create(['role' => 'citizen']);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['full' => 1, 'per_page' => 5]))
            ->assertOk()
            ->assertSee('Registered Accounts')
            ->assertSee('Account')
            ->assertSee('full=1')
            ->assertSee('all_page=2')
            ->assertSee('tbl-stacked tbl-cards', false)
            ->assertSee('data-record-open', false)
            ->assertSee('data-card-reference', false)
            ->assertSee('View Details')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.users.index', ['full' => 1, 'per_page' => 5, 'all_page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_employee_id_suggestion_starts_at_one_and_requires_add_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['users.view']]);
        $expectedEmployeeId = 'BSLCNPH-'.now()->year.'-0001';

        $this->actingAs($admin)->getJson(route('admin.users.employee-id-suggestion'))
            ->assertOk()
            ->assertExactJson(['employeeId' => $expectedEmployeeId]);

        $this->actingAs($staff)->getJson(route('admin.users.employee-id-suggestion'))->assertForbidden();
    }

    public function test_employee_id_suggestion_follows_the_latest_employee_id(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['role' => 'staff']);
        $employee->employeeProfile()->create([
            'employee_id' => 'BSLCNPH-'.now()->year.'-0012',
            'department' => 'Administration',
            'position' => 'Clerk',
        ]);

        $this->actingAs($admin)->getJson(route('admin.users.employee-id-suggestion'))
            ->assertOk()
            ->assertExactJson(['employeeId' => 'BSLCNPH-'.now()->year.'-0013']);
    }

    public function test_administrator_tab_and_status_filter_select_only_matching_rows(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $inactive = User::factory()->create(['role' => 'admin', 'status' => 'inactive']);
        User::factory()->create(['role' => 'staff', 'status' => 'inactive']);

        $this->actingAs($admin)
            ->get(route('admin.users.sections.table', ['users_tab' => 'administrators', 'users_status' => 'inactive']))
            ->assertOk()
            ->assertViewHas('userRecords', fn (Collection $records): bool => $records->keys()->all() === [$inactive->id]);
    }

    public function test_invalid_user_tab_falls_back_to_all_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.users.sections.table', ['users_tab' => 'unknown']))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->getPageName() === 'all_page');
    }

    public function test_users_search_filters_the_directory_before_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'staff', 'name' => 'Visible Staff']);

        $this->actingAs($admin)
            ->get(route('admin.users.sections.table', ['search' => 'no-match']))
            ->assertOk()
            ->assertViewHas('paginator', fn ($paginator): bool => $paginator->total() === 0)
            ->assertDontSee('Visible Staff')
            ->assertSee('name="search"', false)
            ->assertSee('value="no-match"', false);
    }

    public function test_create_validation_reopens_the_create_modal(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->followingRedirects()
            ->post(route('admin.users.store'), [
                'name' => '',
                'email' => 'not-an-email',
                'role' => 'staff',
                'department' => '',
                'position' => '',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertOk()
            ->assertViewHas('createFailed', true)
            ->assertSee('id="createUserModal"', false)
            ->assertSee('class="flex fixed inset-0', false);
    }

    public function test_admin_user_endpoint_does_not_create_citizen_login_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->from(route('admin.users.index'))->post(route('admin.users.store'), [
            'name' => 'Resident Without Account',
            'email' => 'resident@example.test',
            'role' => 'citizen',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasErrors('role');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('citizen_profiles', 0);
    }

    public function test_staff_creation_requires_matching_passwords_and_preserves_the_selected_hire_year(): void
    {
        Http::fake(['https://api.pwnedpasswords.com/range/*' => Http::response('')]);
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'name' => 'New Records Clerk',
            'email' => 'new-records-clerk@example.test',
            'role' => 'staff',
            'employee_id' => 'BSLCNPH-2024-0042',
            'employment_type' => 'full_time',
            'department' => 'Records',
            'position' => 'Clerk',
            'hire_year' => '2024',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'DifferentPass1!',
        ];

        $this->actingAs($admin)->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $payload)
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors(['password_confirmation' => 'Passwords do not match.'])
            ->assertSessionHasInput('hire_year', '2024')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');

        $this->followingRedirects()->post(route('admin.users.store'), $payload)->assertOk()
            ->assertViewHas('createFailed', true)
            ->assertSee('name="hire_year"', false)
            ->assertSee('<option value="2024" selected>', false)
            ->assertSee('Passwords do not match.')
            ->assertDontSee($payload['password'])
            ->assertDontSee($payload['password_confirmation']);

        $payload['password_confirmation'] = $payload['password'];
        foreach (['2024-01-01', (string) (now('Asia/Manila')->year + 1)] as $invalidYear) {
            $this->post(route('admin.users.store'), [...$payload, 'hire_year' => $invalidYear])
                ->assertSessionHasErrors('hire_year');
        }
        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);

        $this->post(route('admin.users.store'), $payload)->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $staff = User::where('email', $payload['email'])->firstOrFail();
        $this->assertSame(2024, $staff->employeeProfile->hire_year);
        $this->assertNull($staff->employeeProfile->date_hired);

        $export = app(UsersExport::class);
        $this->assertSame(2024, array_combine($export->headings(), $export->row($staff))['Date Hired']);
    }

    public function test_update_validation_reopens_the_edit_modal_with_old_input(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->followingRedirects()
            ->put(route('admin.users.update', $staff), [
                'edit_user_id' => $staff->id,
                'name' => 'Changed name',
                'email' => 'not-an-email',
                'role' => 'staff',
                'employment_type' => 'full_time',
                'department' => 'Administration',
                'position' => 'Clerk',
            ])
            ->assertOk()
            ->assertViewHas('reopenId', $staff->id)
            ->assertViewHas('editOld', fn (array $oldInput): bool => $oldInput['name'] === 'Changed name')
            ->assertSee("openEditUserModal({$staff->id}, true);");
    }

    public function test_permission_validation_reopens_the_permissions_modal(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->followingRedirects()
            ->put(route('admin.users.permissions.update', $staff), [
                'permissions_user_id' => $staff->id,
                'permissions' => ['unknown.permission'],
            ])
            ->assertOk()
            ->assertViewHas('permissionsReopenId', $staff->id)
            ->assertSee("openPermissionsModal({$staff->id}, true);");
    }
}
