<?php

namespace Tests\Feature\Reports;

use App\Exports\CitizenWorkbook;
use App\Models\AuditLog;
use App\Models\BlockchainRecord;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportAccessExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-13 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_citizens_are_denied_and_permitted_staff_only_see_self_service_metrics(): void
    {
        $citizen = User::factory()->create(['role' => 'citizen']);
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['reports.view'],
        ]);
        $otherStaff = User::factory()->create([
            'role' => 'staff',
            'name' => 'Other Staff Member',
            'permissions' => ['reports.view'],
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        ServiceRequest::factory()->create([
            'status' => ServiceRequest::APPROVED,
            'processed_by' => $otherStaff->id,
            'processed_at' => now(),
        ]);

        $this->actingAs($citizen)->get(route('admin.reports.index'))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs($staff)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('My workload')
            ->assertSee('Requests awaiting action')
            ->assertSee('Identity reviews in queue')
            ->assertSee('Oldest pending request age')
            ->assertDontSee('Other Staff Member')
            ->assertDontSee('Staff Performance')
            ->assertDontSee('Blockchain Transactions')
            ->assertDontSee('Export');
        $this->actingAs($staff)
            ->get(route('admin.reports.tabs', ['tab' => 'requests']))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs($staff)
            ->get(route('admin.exports.show', ['module' => 'reports', 'format' => 'csv']))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs($staff)
            ->get(route('admin.exports.show', ['module' => 'reports', 'format' => 'pdf']))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();
    }

    public function test_invalid_dates_and_unknown_filter_values_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'from' => '2026-11-10',
                'to' => '2026-11-09',
            ]))
            ->assertSessionHasErrors('to');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'from' => '2026-11-01',
                'to' => '2026-11-13',
                'document_type' => 'unknown-type',
            ]))
            ->assertSessionHasErrors('document_type');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'from' => '2020-01-01',
                'to' => '2026-01-02',
            ]))
            ->assertSessionHasErrors('to');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'from' => '2026-11-01',
                'to' => '2026-11-13',
                'grouping' => 'weekly',
            ]))
            ->assertSessionHasErrors('grouping');

        $this->actingAs($admin)
            ->get(route('admin.reports.tabs', [
                'tab' => 'citizens',
                'from' => '2026-11-10',
                'to' => '2026-11-09',
            ]))
            ->assertSessionHasErrors('to');
    }

    public function test_report_page_uses_default_daily_filters_and_displays_all_report_tabs(): void
    {
        $serviceRequest = ServiceRequest::factory()->create([
            'reference_number' => 'REPORT-TABLE-0001',
            'created_at' => Carbon::parse('2026-11-12 08:00:00'),
        ]);
        $issuedDocument = IssuedDocument::factory()->for($serviceRequest)->create([
            'issued_at' => Carbon::parse('2026-11-12 08:00:00'),
        ]);
        BlockchainRecord::factory()->for($issuedDocument, 'issuedDocument')->create([
            'recorded_at' => Carbon::parse('2026-11-12 08:00:00'),
            'created_at' => Carbon::parse('2026-11-12 08:00:00'),
            'tx_hash' => '0x'.str_repeat('a', 64),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        ServiceRequest::factory()->create([
            'status' => ServiceRequest::RESUBMISSION_REQUIRED,
            'created_at' => Carbon::parse('2026-11-12 08:00:00'),
        ]);
        $page = $this->actingAs($admin)->get(route('admin.reports.index'));
        $page->assertOk()
            ->assertSee('data-lazy-section', false)
            ->assertSee('Service Requests')
            ->assertSee('Citizens &amp; KYC', false)
            ->assertSee('Verification &amp; Ledger', false)
            ->assertSee('Staff Performance')
            ->assertSee('Reports &amp; Analytics', false)
            ->assertSee('Filters')
            ->assertSee('Customize Export')
            ->assertSee('Export All')
            ->assertDontSee('aria-label="Report pulse"', false)
            ->assertSee('CSV (opens in Excel)')
            ->assertSee('PDF')
            ->assertSee('value="2026-10-15"', false)
            ->assertSee('value="2026-11-13"', false)
            ->assertSee('data-report-preset="month"', false)
            ->assertSee('data-report-preset="last30"', false)
            ->assertSee('<option value="daily" selected>', false)
            ->assertDontSee('data-report-chart=', false)
            ->assertDontSee('Permit request list');

        $pulse = $this->actingAs($admin)->get(route('admin.reports.sections.pulse'));
        $pulse->assertOk()
            ->assertViewHas('insights')
            ->assertDontSee('aria-label="Report pulse"', false);

        $requests = $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'requests']));
        $requests->assertOk()
            ->assertSee('Corrections required')
            ->assertSee('Permit request list')
            ->assertSee('Average Processing Time')
            ->assertSee('Application Trends')
            ->assertSee('Most Requested Services');
        $this->assertGreaterThanOrEqual(2, substr_count($requests->getContent(), 'data-report-chart='));

        $citizens = $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'citizens']));
        $citizens->assertOk()
            ->assertSee('Registered citizens')
            ->assertSee('Identity Status')
            ->assertSee('Identity Review Decisions')
            ->assertSee('Verification completion');

        $verification = $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'verification']));
        $verification->assertOk()
            ->assertSee('Blockchain Transactions')
            ->assertSee('Document Verification')
            ->assertDontSee('Staff Performance')
            ->assertSee('Open ledger')
            ->assertSee('Transaction Activity')
            ->assertSee('Verification attempts');

        $staff = $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'staff']));
        $staff->assertOk()
            ->assertSee('Performance Comparison')
            ->assertSee('report-staff-performance');
    }

    public function test_reports_full_page_fallback_renders_the_selected_tab_and_chart_data(): void
    {
        ServiceRequest::factory()->create([
            'created_at' => Carbon::parse('2026-11-12 08:00:00'),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'full' => 1,
                'tab' => 'requests',
                'from' => '2026-11-01',
                'to' => '2026-11-13',
                'grouping' => 'daily',
            ]))
            ->assertOk()
            ->assertSee('Service Requests')
            ->assertSee('Permit request list')
            ->assertSee('full=1')
            ->assertSee('tab=citizens')
            ->assertSee('<caption class="sr-only">Application trends, daily grouping</caption>', false)
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.reports.index', [
            'full' => 1,
            'tab' => 'citizens',
            'from' => '2026-11-01',
            'to' => '2026-11-13',
            'grouping' => 'daily',
        ]))
            ->assertOk()
            ->assertSee('Identity Status')
            ->assertDontSee('Permit request list')
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_report_tables_show_shared_empty_states_when_the_period_has_no_rows(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertDontSee('No data in this period.');

        $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'requests']))
            ->assertOk()
            ->assertSee('No data in this period.');

        $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'citizens']))
            ->assertOk()
            ->assertSee('No decisions');

        $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'verification']))
            ->assertOk()
            ->assertSee('No transactions in this period.')
            ->assertSee('No attempts');

        $this->actingAs($admin)
            ->get(route('admin.reports.tabs', ['tab' => 'staff']))
            ->assertOk()
            ->assertSee('No staff data in this period.')
            ->assertSee('data-table-search', false)
            ->assertSee('data-table-key="report-staff-performance"', false)
            ->assertSee('placeholder="Search staff..."', false);
    }

    public function test_report_tab_filters_are_applied_and_cached_separately(): void
    {
        ServiceRequest::factory()->create([
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'created_at' => Carbon::parse('2026-11-12 08:00:00'),
        ]);
        ServiceRequest::factory()->count(2)->create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_RESIDENCY,
            'created_at' => Carbon::parse('2026-11-12 09:00:00'),
        ]);
        ServiceRequest::factory()->create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_RESIDENCY,
            'created_at' => Carbon::parse('2026-10-31 23:59:59'),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $baseFilters = [
            'from' => '2026-11-01',
            'to' => '2026-11-13',
            'grouping' => 'monthly',
        ];

        $clearance = $this->actingAs($admin)->get(route('admin.reports.tabs', [
            'tab' => 'requests',
            ...$baseFilters,
            'permit_type' => ServiceRequest::BARANGAY_CLEARANCE,
        ]));
        $clearance->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 1)
            ->assertSee('Monthly applications');

        $residency = $this->actingAs($admin)->get(route('admin.reports.tabs', [
            'tab' => 'requests',
            ...$baseFilters,
            'permit_type' => ServiceRequest::CERTIFICATE_OF_RESIDENCY,
        ]));
        $residency->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 2);
    }

    public function test_dashboard_comparison_badges_use_the_equal_length_previous_period(): void
    {
        ServiceRequest::factory()->create(['created_at' => Carbon::parse('2026-10-31 23:59:59')]);
        ServiceRequest::factory()->count(2)->create(['created_at' => Carbon::parse('2026-11-01 00:00:00')]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.reports.tabs', [
                'tab' => 'requests',
                'from' => '2026-11-01',
                'to' => '2026-11-13',
            ]))
            ->assertOk()
            ->assertSee('100.0% vs prior');
    }

    public function test_csv_is_filtered_bom_encoded_formula_safe_and_excludes_personal_data(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'name' => 'Admin Exporter',
        ]);
        $citizen = User::factory()->create([
            'role' => 'citizen',
            'name' => 'Sensitive Applicant Name',
            'email' => 'sensitive@example.test',
        ]);
        ServiceRequest::factory()->create([
            'user_id' => $citizen->id,
            'reference_number' => 'PRIVATE-REFERENCE-001',
            'applicant_name' => 'Sensitive Applicant Name',
            'address' => 'Private Residential Address',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'created_at' => Carbon::parse('2026-11-12 08:00:00'),
        ]);
        foreach (
            [
                '=HYPERLINK("https://example.test","open")',
                '+SUM(1,1)',
                '-1+1',
                '@SUM(A1:A2)',
            ] as $serviceType
        ) {
            ServiceRequest::factory()->create([
                'user_id' => $citizen->id,
                'service_type' => $serviceType,
                'created_at' => Carbon::parse('2026-11-12 09:00:00'),
            ]);
        }
        ServiceRequest::factory()->create([
            'service_type' => 'OUTSIDE-FILTER',
            'created_at' => Carbon::parse('2026-10-12 08:00:00'),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.exports.show', [
            'module' => 'reports',
            'format' => 'csv',
            'from' => '2026-11-01',
            'to' => '2026-11-13',
        ]));

        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+SUM", $csv);
        $this->assertStringContainsString("'-1+1", $csv);
        $this->assertStringContainsString("'@SUM", $csv);
        $this->assertStringNotContainsString('OUTSIDE-FILTER', $csv);
        $this->assertStringNotContainsString('PRIVATE-REFERENCE-001', $csv);
        $this->assertStringNotContainsString('Sensitive Applicant Name', $csv);
        $this->assertStringNotContainsString('sensitive@example.test', $csv);
        $this->assertStringNotContainsString('Private Residential Address', $csv);

        $audit = AuditLog::query()->where('action', 'report_csv_exported')->sole();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame([
            'module' => 'reports',
            'format' => 'csv',
            'filters' => [
                'from' => '2026-11-01',
                'to' => '2026-11-13',
                'permit_type' => null,
                'grouping' => 'daily',
            ],
        ], $audit->new_values);
        $this->assertNotNull($audit->created_at);
    }

    public function test_pdf_export_returns_a_pdf_and_audits_only_export_metadata(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Report Generator']);

        $response = $this->actingAs($admin)->get(route('admin.exports.show', [
            'module' => 'reports',
            'format' => 'pdf',
            'from' => '2026-11-01',
            'to' => '2026-11-13',
        ]));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $audit = AuditLog::query()->where('action', 'report_pdf_exported')->sole();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame('pdf', $audit->new_values['format']);
        $this->assertSame('2026-11-01', $audit->new_values['filters']['from']);
        $this->assertArrayNotHasKey('summary', $audit->new_values);
    }

    public function test_csv_contains_all_admin_report_sections_and_no_citizen_pii(): void
    {
        $citizen = User::factory()->create([
            'role' => 'citizen',
            'name' => 'Private Citizen Name',
            'email' => 'private-citizen@example.test',
        ]);
        ServiceRequest::factory()->create([
            'user_id' => $citizen->id,
            'applicant_name' => 'Private Citizen Name',
            'address' => 'Private Citizen Address',
            'created_at' => Carbon::parse('2026-11-12 08:00:00'),
        ]);

        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.exports.show', [
                'module' => 'reports',
                'format' => 'csv',
                'from' => '2026-11-01',
                'to' => '2026-11-13',
            ]));

        $csv = $response->streamedContent();
        foreach (
            [
                'Service Requests',
                'Citizen Verification',
                'Staff Performance',
                'Blockchain Transactions',
                'Document Verification',
                'Insights',
            ] as $section
        ) {
            $this->assertStringContainsString($section, $csv);
        }
        $this->assertStringNotContainsString('Private Citizen Name', $csv);
        $this->assertStringNotContainsString('private-citizen@example.test', $csv);
        $this->assertStringNotContainsString('Private Citizen Address', $csv);
    }

    public function test_filter_controls_preserve_the_category_and_reopen_for_reversed_dates(): void
    {
        $page = route('admin.reports.index', ['tab' => 'staff', 'from' => '2026-11-01', 'to' => '2026-11-13']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get($page)
            ->assertOk()
            ->assertSee('name="tab" value="staff"', false)
            ->assertSee('data-report-tab="staff"', false);

        $this->from($page)->get(route('admin.reports.index', [
            'tab' => 'staff', 'from' => '2026-11-10', 'to' => '2026-11-09',
        ]))->assertRedirect($page)->assertSessionHasErrors('to');

        $this->get($page)->assertOk()
            ->assertSee('name="tab" value="staff"', false)
            ->assertSee('value="2026-11-10"', false)
            ->assertSee('value="2026-11-09"', false);
    }

    public function test_custom_export_includes_only_selected_datasets(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $dataset = ['requests-trends', 'citizen-registrations'];
        $response = $this->actingAs($admin)->get(route('admin.exports.show', [
            'module' => 'reports', 'format' => 'csv', 'scope' => 'custom', 'datasets' => $dataset,
        ]))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Application trends', $csv);
        $this->assertStringContainsString('Citizen registrations', $csv);
        $this->assertStringNotContainsString('Request summary', $csv);
        $this->assertStringNotContainsString('Citizen Verification', $csv);
        $this->assertStringNotContainsString('Staff Performance', $csv);
        $this->assertSame($dataset, AuditLog::query()->where('action', 'report_csv_exported')->sole()->new_values['filters']['datasets']);

        $this->getJson(route('admin.exports.show', ['module' => 'reports', 'scope' => 'custom']))
            ->assertUnprocessable()->assertJsonValidationErrors('datasets');
        $this->getJson(route('admin.exports.show', ['module' => 'reports', 'scope' => 'custom', 'datasets' => ['private-identities']]))
            ->assertUnprocessable()->assertJsonValidationErrors('datasets.0');
    }

    public function test_export_all_includes_ledger_and_staff_outside_the_dashboard_preview(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        for ($index = 0; $index < 11; $index++) {
            $staff = User::factory()->create(['role' => 'staff', 'name' => "Report Staff {$index}"]);
            $request = ServiceRequest::factory()->create([
                'reference_number' => "REPORT-REFERENCE-{$index}",
                'status' => ServiceRequest::APPROVED,
                'created_at' => now()->subDays(2),
                'processed_by' => $staff->id,
                'processed_at' => now()->subDay(),
            ]);
            $issuedDocument = IssuedDocument::factory()->for($request, 'serviceRequest')->create();
            BlockchainRecord::factory()->for($issuedDocument)->create([
                'created_at' => now()->subMinutes(11 - $index),
            ]);
        }

        $this->actingAs($admin)->get(route('admin.reports.tabs', ['tab' => 'verification']))
            ->assertOk()->assertSee('Showing 5 of 11')->assertDontSee('REPORT-REFERENCE-0');
        $this->get(route('admin.reports.tabs', ['tab' => 'staff']))
            ->assertOk()->assertDontSee('Report Staff 10');

        $response = $this->get(route('admin.exports.show', [
            'module' => 'reports', 'format' => 'csv', 'scope' => 'all',
        ]))->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('REPORT-REFERENCE-0', $csv);
        $this->assertStringContainsString('Report Staff 10', $csv);
        $this->assertStringContainsString('Citizen registrations', $csv);
        $this->assertStringContainsString('Transaction activity', $csv);
    }

    public function test_custom_excel_export_is_a_workbook_with_the_selected_data(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.exports.show', [
                'module' => 'reports', 'format' => 'xlsx', 'scope' => 'custom', 'datasets' => ['requests-summary'],
            ]))
            ->assertOk()
            ->assertHeader('content-type', CitizenWorkbook::CONTENT_TYPE);
        $path = tempnam(sys_get_temp_dir(), 'report-workbook-');
        $archive = new \ZipArchive;

        try {
            file_put_contents($path, $response->streamedContent());
            $this->assertTrue($archive->open($path));
            $worksheet = $archive->getFromName('xl/worksheets/sheet1.xml');
            $archive->close();
            $this->assertStringContainsString('Request summary', $worksheet);
            $this->assertStringNotContainsString('Application trends', $worksheet);
        } finally {
            unlink($path);
        }
    }

    public function test_csv_export_route_is_throttled(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $url = route('admin.exports.show', [
            'module' => 'reports',
            'format' => 'csv',
            'from' => '2026-11-01',
            'to' => '2026-11-13',
        ]);

        for ($request = 0; $request < 10; $request++) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->actingAs($admin)->get($url)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Too many attempts');
    }
}
