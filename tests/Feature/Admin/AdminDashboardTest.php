<?php

namespace Tests\Feature\Admin;

use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BlockchainHealthService;
use App\Services\BlockchainRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_warnings_are_permission_scoped_and_do_not_call_the_rpc(): void
    {
        config(['blockchain.heartbeat_minutes' => 5, 'blockchain.low_balance_eth' => '0.01']);
        $this->mock(BlockchainRegistry::class)->shouldNotReceive('contractInfo');
        app(BlockchainHealthService::class)->heartbeat('worker');
        $this->travel(6)->minutes();
        Cache::put('blockchain.info', ['issuerAuthorized' => false, 'balance' => '0.01'], 30);
        $url = route('admin.dashboard.sections.stats');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get($url)
            ->assertOk()->assertSee('Queue worker heartbeat overdue')->assertSee('issuer is not authorized')
            ->assertDontSee('Low issuer balance')->assertSee(route('admin.smart-contracts.index'));
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['permits.review']]);
        $this->actingAs($staff)->get($url)->assertOk()->assertDontSee('heartbeat overdue')
            ->assertDontSee('issuer is not authorized')->assertDontSee(route('admin.smart-contracts.index'));
    }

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
        ServiceRequest::factory()->create(['status' => ServiceRequest::PENDING]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['full' => 1]))
            ->assertOk()
            ->assertSee('Total Citizens')
            ->assertSeeInOrder(['Permit Requests This Year', 'Request Status', 'Recent Permit Requests', 'Permit Analytics'])
            ->assertSee('data-report-chart="trend"', false)
            ->assertSee('Share of requests')
            ->assertSee('100.0%')
            ->assertSee('data-semicircle', false)
            ->assertSee('<caption class="sr-only">Permit requests per month</caption>', false)
            ->assertDontSee('Shortcuts')
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_permit_analytics_ranks_recent_submissions_and_uses_recorded_decision_times(): void
    {
        $this->travelTo(now()->setDate(2026, 6, 15)->setTime(12, 0));
        $firstDay = today()->subDays(29);

        ServiceRequest::factory()->create([
            'status' => ServiceRequest::APPROVED,
            'created_at' => $firstDay,
            'processed_at' => $firstDay->copy()->addHours(6),
        ]);
        ServiceRequest::factory()->create([
            'status' => ServiceRequest::REJECTED,
            'processed_at' => null,
        ]);
        ServiceRequest::factory()->create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_INDIGENCY,
            'status' => ServiceRequest::PENDING,
        ]);
        ServiceRequest::factory()->create([
            'service_type' => ServiceRequest::BUSINESS_CLEARANCE,
            'status' => ServiceRequest::APPROVED,
            'created_at' => $firstDay->copy()->subSecond(),
            'processed_at' => $firstDay->copy()->addHours(12),
        ]);

        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.dashboard.sections.recent'));

        $response
            ->assertOk()
            ->assertSee('Last 30 days by submission date')
            ->assertSee(route('admin.reports.index', [
                'tab' => 'requests',
                'from' => $firstDay->toDateString(),
                'to' => today()->toDateString(),
            ]))
            ->assertSeeInOrder(['Most requested services', 'Barangay Clearance', 'Certificate of Indigency'])
            ->assertSee('50.0%')
            ->assertSee('6.00')
            ->assertSee('66.7%')
            ->assertSee('33.3%')
            ->assertDontSee('Business Clearance')
            ->assertViewHas('permitAnalytics.top_services.0.value', 2);

        $this->assertMatchesRegularExpression('/<a\b[^>]*>\s*View Reports\s*<\/a>/', $response->getContent());
    }

    public function test_permit_analytics_shows_empty_states_and_uses_admin_report_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['reports.view', 'permits.review']]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard.sections.charts'))
            ->assertOk()
            ->assertSee('Request Status')
            ->assertDontSee('Permit Analytics');

        $this->get(route('admin.dashboard.sections.recent'))
            ->assertOk()
            ->assertSee('No decisions yet')
            ->assertSee('No recorded times')
            ->assertSee('No permit requests in this period.')
            ->assertDontSee('Share of requests');

        $this->actingAs($staff)
            ->get(route('admin.dashboard.sections.recent'))
            ->assertOk()
            ->assertSee('Recent Permit Requests')
            ->assertDontSee('Permit Analytics')
            ->assertViewHas('permitAnalytics', fn ($analytics): bool => $analytics === null);

        $this->get(route('admin.dashboard', ['full' => 1]))
            ->assertOk()
            ->assertDontSee('Permit Analytics');
    }

    public function test_recent_permit_requests_include_only_review_queue_statuses(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);

        $request = ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-DASH-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Test Applicant',
            'address' => 'Barangay San Luis',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);

        $requests = collect([
            'BRGY-DASH-PROCESSING' => ServiceRequest::PROCESSING,
            'BRGY-DASH-RESUBMISSION' => ServiceRequest::RESUBMISSION_REQUIRED,
            'BRGY-DASH-APPROVED' => ServiceRequest::APPROVED,
            'BRGY-DASH-REJECTED' => ServiceRequest::REJECTED,
            'BRGY-DASH-CANCELLED' => ServiceRequest::CANCELLED,
        ])->map(fn (string $status, string $reference): ServiceRequest => ServiceRequest::factory()->create([
            'reference_number' => $reference,
            'status' => $status,
        ]));

        $this->actingAs($staff)
            ->get(route('admin.dashboard.sections.recent'))
            ->assertOk()
            ->assertSee('data-permit-request-row', false)
            ->assertSee('data-permit-request-link', false)
            ->assertSee('data-card-action', false)
            ->assertSee('data-card-reference aria-hidden="true"', false)
            ->assertSee('View Request')
            ->assertSee('aria-describedby="permit-reference-'.$request->id.'"', false)
            ->assertSee('href="'.route('admin.permits.show', $request).'"', false)
            ->assertSee('href="'.route('admin.permits.show', $requests['BRGY-DASH-PROCESSING']).'"', false)
            ->assertSee('BRGY-DASH-0001')
            ->assertSee('BRGY-DASH-PROCESSING')
            ->assertSee('BRGY-DASH-RESUBMISSION')
            ->assertDontSee('Citizen')
            ->assertDontSee('Test Applicant')
            ->assertDontSee('BRGY-DASH-APPROVED')
            ->assertDontSee('BRGY-DASH-REJECTED')
            ->assertDontSee('BRGY-DASH-CANCELLED');

        $this->get(route('admin.permits.show', $request))
            ->assertOk()
            ->assertSee($request->reference_number);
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

    public function test_shortcuts_are_removed_from_admin_and_staff_dashboards(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review'],
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Shortcuts');

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Shortcuts');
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
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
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
