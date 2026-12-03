<?php

namespace Tests\Feature\Admin;

use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_marks_report_charts_for_initialization(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-reports-page', false);
    }

    public function test_dashboard_full_page_fallback_renders_deferred_sections_without_javascript(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['full' => 1]))
            ->assertOk()
            ->assertSee('Total Citizens')
            ->assertSee('Permit Requests This Year')
            ->assertSee('Request Status')
            ->assertSee('Recent Permit Requests')
            ->assertSee('<caption class="sr-only">Permit requests per month</caption>', false)
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_recent_permit_requests_include_only_review_queue_statuses(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);

        ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-DASH-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);

        foreach ([
            'BRGY-DASH-PROCESSING' => ServiceRequest::PROCESSING,
            'BRGY-DASH-RESUBMISSION' => ServiceRequest::RESUBMISSION_REQUIRED,
            'BRGY-DASH-APPROVED' => ServiceRequest::APPROVED,
            'BRGY-DASH-REJECTED' => ServiceRequest::REJECTED,
            'BRGY-DASH-CANCELLED' => ServiceRequest::CANCELLED,
        ] as $reference => $status) {
            ServiceRequest::factory()->create(['reference_number' => $reference, 'status' => $status]);
        }

        $this->actingAs($staff)
            ->get(route('admin.dashboard.sections.recent'))
            ->assertOk()
            ->assertSee('BRGY-DASH-0001')
            ->assertSee('BRGY-DASH-PROCESSING')
            ->assertSee('BRGY-DASH-RESUBMISSION')
            ->assertDontSee('BRGY-DASH-APPROVED')
            ->assertDontSee('BRGY-DASH-REJECTED')
            ->assertDontSee('BRGY-DASH-CANCELLED');
    }

    public function test_pending_permit_count_includes_processing_requests(): void
    {
        ServiceRequest::factory()->create(['status' => ServiceRequest::PENDING]);
        ServiceRequest::factory()->create(['status' => ServiceRequest::PROCESSING]);
        ServiceRequest::factory()->create(['status' => ServiceRequest::APPROVED]);
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.dashboard.sections.stats'));

        $response->assertOk()
            ->assertSee('2');
    }

    public function test_user_management_shortcut_is_only_shown_to_admins(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review'],
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertDontSee('User & Role Management');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertSee('User & Role Management');
    }

    public function test_staff_dashboard_shows_workload_from_permitted_shared_queues(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'identity.review'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        ServiceRequest::factory()->create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-WORKLOAD-0001',
            'status' => ServiceRequest::PENDING,
            'created_at' => now()->subDays(4),
        ]);
        IdentityVerification::factory()->create([
            'user_id' => $citizen->id,
            'status' => IdentityVerification::PENDING,
        ]);

        $response = $this->actingAs($staff)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('data-lazy-section', false);

        $workload = $this->actingAs($staff)
            ->get(route('admin.dashboard.sections.workload'));

        $workload->assertOk()
            ->assertSee('My workload')
            ->assertSee('Requests awaiting action')
            ->assertSee('Identity reviews in queue')
            ->assertSee('BRGY-WORKLOAD-0001');

        // Whitespace-tolerant: matches "4 days" even if the markup wraps across lines.
        $this->assertMatchesRegularExpression('/\b4\s+days\s+old\b/', $workload->getContent());
    }

    public function test_recent_permit_section_requires_permit_review_permission(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => [],
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard.sections.recent'))
            ->assertForbidden();
    }

    public function test_recent_permit_section_is_not_rendered_without_review_permission(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => [],
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.dashboard.sections.recent'), false);

        $this->actingAs($staff)
            ->get(route('admin.dashboard', ['full' => 1]))
            ->assertOk()
            ->assertDontSee('Recent Permit Requests');
    }
}
