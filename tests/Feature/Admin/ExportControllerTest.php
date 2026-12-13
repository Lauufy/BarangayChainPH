<?php

namespace Tests\Feature\Admin;

use App\Exports\CitizenWorkbook;
use App\Models\AuditLog;
use App\Models\BlockchainRecord;
use App\Models\CitizenProfile;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ExportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_downloads_a_timestamped_formula_safe_csv_and_export_is_audited(): void
    {
        $this->travelTo('2026-11-16 19:03:02');
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create([
            'role' => 'citizen',
            'name' => '=HYPERLINK("https://example.test","open")',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.exports.show', ['module' => 'users']));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertMatchesRegularExpression(
            '/attachment; filename="?users-2026-11-16-190302\.csv"?/',
            (string) $response->headers->get('content-disposition')
        );
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $headings = str_getcsv(ltrim(explode("\n", $csv)[0], "\xEF\xBB\xBF"));
        $this->assertSame('ID', $headings[0]);
        $this->assertSame('Name', $headings[1]);
        $this->assertContains('Date Created', $headings);
        $this->assertStringContainsString("'=HYPERLINK", $csv);

        $audit = AuditLog::query()->where('action', 'admin_users_csv_exported')->sole();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame([
            'module' => 'users',
            'format' => 'csv',
            'filters' => [],
        ], $audit->new_values);
        $this->assertNotNull($audit->created_at);
    }

    public function test_users_export_respects_the_selected_tab(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'staff', 'name' => 'Staff Only Record']);
        User::factory()->create(['role' => 'citizen', 'name' => 'Citizen Export Record']);

        $csv = $this->actingAs($admin)
            ->get(route('admin.exports.show', ['module' => 'users', 'users_tab' => 'citizens']))
            ->streamedContent();

        $this->assertStringContainsString('Citizen Export Record', $csv);
        $this->assertStringNotContainsString('Staff Only Record', $csv);
    }

    public function test_users_export_ignores_the_client_side_search_parameter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'citizen', 'name' => 'Matching Search Record']);
        User::factory()->create(['role' => 'citizen', 'name' => 'Unrelated Search Record']);

        $csv = $this->actingAs($admin)
            ->get(route('admin.exports.show', ['module' => 'users', 'search' => 'Matching Search']))
            ->streamedContent();

        $this->assertStringContainsString('Matching Search Record', $csv);
        $this->assertStringContainsString('Unrelated Search Record', $csv);
    }

    public function test_audit_log_export_uses_server_filters_and_ignores_local_table_search(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $otherUser = User::factory()->create(['role' => 'staff']);
        AuditLog::create([
            'user_id' => $admin->id,
            'user_role' => 'admin',
            'action' => 'service_requests.updated',
            'subject_type' => ServiceRequest::class,
            'subject_id' => '101',
            'old_values' => ['status' => 'pending'],
            'new_values' => ['status' => 'approved'],
            'created_at' => '2026-11-16 10:00:00',
        ]);
        AuditLog::create([
            'user_id' => $otherUser->id,
            'user_role' => 'staff',
            'action' => 'service_requests.updated',
            'subject_type' => ServiceRequest::class,
            'subject_id' => '102',
            'created_at' => '2026-11-15 10:00:00',
        ]);

        $csv = $this->actingAs($admin)->get(route('admin.exports.show', [
            'module' => 'audit-logs',
            'user_id' => $admin->id,
            'action' => 'service_requests.updated',
            'date' => '2026-11-16',
            'search' => 'not-in-record',
        ]))->streamedContent();

        $this->assertStringContainsString('Service Request #101', $csv);
        $this->assertStringNotContainsString('Service Request #102', $csv);
    }

    public function test_blockchain_export_ignores_the_client_side_search_parameter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $document = IssuedDocument::factory()->create(['document_number' => 'MATCH-LEDGER-001']);
        BlockchainRecord::factory()->for($document, 'issuedDocument')->create(['tx_hash' => '0xmatch']);
        $otherDocument = IssuedDocument::factory()->create(['document_number' => 'OTHER-LEDGER-002']);
        BlockchainRecord::factory()->for($otherDocument, 'issuedDocument')->create(['tx_hash' => '0xother']);

        $csv = $this->actingAs($admin)
            ->get(route('admin.exports.show', ['module' => 'blockchain-ledger', 'search' => 'MATCH-LEDGER']))
            ->streamedContent();

        $this->assertStringContainsString('MATCH-LEDGER-001', $csv);
        $this->assertStringContainsString('OTHER-LEDGER-002', $csv);
    }

    public function test_document_authentication_export_ignores_the_client_side_search_parameter(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $matching = ServiceRequest::factory()->create(['applicant_name' => 'Matched Export Applicant']);
        IssuedDocument::factory()->for($matching)->create(['document_number' => 'DOC-MATCH-001']);
        $other = ServiceRequest::factory()->create(['applicant_name' => 'Other Export Applicant']);
        IssuedDocument::factory()->for($other)->create(['document_number' => 'DOC-OTHER-002']);

        $csv = $this->actingAs($admin)
            ->get(route('admin.exports.show', ['module' => 'document-authentication', 'search' => 'Matched Export']))
            ->streamedContent();

        $this->assertStringContainsString('DOC-MATCH-001', $csv);
        $this->assertStringContainsString('DOC-OTHER-002', $csv);
    }

    public function test_staff_without_the_module_permission_gets_forbidden_and_unknown_module_gets_not_found(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => []]);
        $this->actingAs($staff)
            ->get(route('admin.exports.show', ['module' => 'permits']))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.exports.show', ['module' => 'unknown']))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
    }

    public function test_permitted_staff_can_download_their_module_export_as_a_pdf(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review'],
        ]);
        ServiceRequest::factory()->create(['reference_number' => 'PDF-PERMIT-001']);

        $response = $this->actingAs($staff)
            ->get(route('admin.exports.show', ['module' => 'permits', 'format' => 'pdf']));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_legacy_export_routes_redirect_to_the_shared_endpoint(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.users.export', ['users_tab' => 'citizens']))
            ->assertRedirect(route('admin.exports.show', [
                'module' => 'users',
                'format' => 'csv',
                'users_tab' => 'citizens',
            ]));

        $this->get(route('admin.reports.export.csv', ['from' => '2026-11-01']))
            ->assertRedirect(route('admin.exports.show', [
                'module' => 'reports',
                'format' => 'csv',
                'from' => '2026-11-01',
            ]));

        $this->get(route('admin.reports.export.pdf', ['from' => '2026-11-01']))
            ->assertRedirect(route('admin.exports.show', [
                'module' => 'reports',
                'format' => 'pdf',
                'from' => '2026-11-01',
            ]));
    }

    public function test_unknown_export_format_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.exports.show', ['module' => 'users', 'format' => 'xlsx']))
            ->assertSessionHasErrors('format');
    }

    #[TestWith(['all', ['=1+2 & Ñ', 'Same day', 'Prior day', 'Next day', 'Resident without an account', 'Resident the next day']])]
    #[TestWith(['registered', ['=1+2 & Ñ', 'Same day', 'Prior day', 'Next day', 'Staff member', 'Export Admin']])]
    #[TestWith(['date', ['=1+2 & Ñ', 'Same day', 'Staff member', 'Resident without an account']])]
    public function test_directory_excel_contains_only_records_in_the_selected_scope(string $scope, array $expectedNames): void
    {
        config(['app.timezone' => 'UTC']);
        $this->travelTo('2026-12-09 19:03:02');
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Export Admin', 'created_at' => '2026-12-09 16:00:00']);
        $citizen = User::factory()->create([
            'role' => 'citizen',
            'name' => '=1+2 & Ñ',
            'email' => 'citizen-export@example.test',
            'phone' => '09171234567',
            'created_at' => '2026-12-08 16:00:00',
        ]);
        CitizenProfile::query()->create([
            'user_id' => $citizen->id,
            'resident_number' => 'CTZ-2026-01-TEST',
            'full_name' => 'Linked resident',
            'date_of_birth' => '1990-01-12',
            'barangay' => 'San Luis',
        ]);
        $resident = CitizenProfile::query()->make([
            'full_name' => 'Resident without an account',
            'date_of_birth' => '1991-02-13',
            'barangay' => 'San Luis',
        ]);
        $resident->forceFill(['created_at' => '2026-12-08 16:00:00'])->save();
        $nextResident = CitizenProfile::query()->make(['full_name' => 'Resident the next day']);
        $nextResident->forceFill(['created_at' => '2026-12-09 16:00:00'])->save();
        $superseded = CitizenProfile::query()->make(['full_name' => 'Superseded resident']);
        $superseded->forceFill(['created_at' => '2026-12-09 10:00:00', 'superseded_by_profile_id' => $resident->id])->save();
        User::factory()->create(['role' => 'citizen', 'status' => 'suspended', 'name' => 'Same day', 'created_at' => '2026-12-09 15:59:59']);
        User::factory()->create(['role' => 'citizen', 'name' => 'Prior day', 'created_at' => '2026-12-08 15:59:59']);
        User::factory()->create(['role' => 'citizen', 'name' => 'Next day', 'created_at' => '2026-12-09 16:00:00']);
        User::factory()->create(['role' => 'staff', 'status' => 'inactive', 'name' => 'Staff member', 'created_at' => '2026-12-09 10:00:00']);

        $temporaryWorkbooks = File::glob(storage_path('app/private/citizen-workbook-*'));
        $response = $this->actingAs($admin)->getJson(route('admin.exports.show', [
            'module' => 'citizen-accounts',
            'format' => 'xlsx',
            'scope' => $scope,
            'date' => '2026-12-09',
            'users_tab' => 'employees',
            'users_status' => 'active',
        ]))->assertOk()
            ->assertDownload('citizen-accounts-2026-12-09-190302.xlsx')
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $contents = $response->streamedContent();
        $this->assertSame($temporaryWorkbooks, File::glob(storage_path('app/private/citizen-workbook-*')));
        $path = tempnam(storage_path('app/private'), 'test-xlsx-');
        try {
            file_put_contents($path, $contents);
            $archive = new ZipArchive;
            $this->assertTrue($archive->open($path, ZipArchive::CHECKCONS));
            try {
                $worksheet = simplexml_load_string($archive->getFromName('xl/worksheets/sheet1.xml'));
            } finally {
                $archive->close();
            }
            $worksheet->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $this->assertSame([], $worksheet->xpath('//s:f'));
            $this->assertSame([], $worksheet->xpath('//s:c[@t!="inlineStr"]'));
            $rows = array_map(
                fn ($row): array => array_map(fn ($cell): string => (string) $cell->is->t, iterator_to_array($row->c, false)),
                $worksheet->xpath('//s:row')
            );
            $this->assertSame(['Resident / Employee ID', 'Name', 'Email', 'Phone', 'Account Status', 'Date Created (PHT)', 'Role'], array_shift($rows));
            $this->assertEqualsCanonicalizing($expectedNames, array_column($rows, 1));
            $byName = array_column($rows, null, 1);
            $this->assertSame(
                ['CTZ-2026-01-TEST', '=1+2 & Ñ', 'citizen-export@example.test', '09171234567', 'Active', '2026-12-09', 'Citizen'],
                $byName['=1+2 & Ñ'] ?? null
            );
            $this->assertSame('Suspended', $byName['Same day'][4]);
            if ($scope !== 'registered') {
                $this->assertSame('No online account', $byName['Resident without an account'][4]);
            }
            if ($scope !== 'all') {
                $this->assertSame('Inactive', $byName['Staff member'][4]);
                $this->assertSame('Employee', $byName['Staff member'][6]);
            }

            $audit = AuditLog::query()->where('action', 'admin_users_citizen_xlsx_exported')->sole();
            $this->assertSame($admin->id, $audit->user_id);
            $this->assertSame($scope, $audit->new_values['filters']['scope']);
            $this->assertSame($scope === 'date' ? '2026-12-09' : null, $audit->new_values['filters']['date'] ?? null);
        } finally {
            unlink($path);
        }
    }

    public function test_admin_can_download_a_pdf_for_the_selected_citizen_creation_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'citizen', 'created_at' => '2026-12-09 10:00:00']);

        $response = $this->actingAs($admin)->get(route('admin.exports.show', [
            'module' => 'citizen-accounts',
            'format' => 'pdf',
            'scope' => 'date',
            'date' => '2026-12-09',
        ]))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('content-disposition'));
        $audit = AuditLog::query()->where('action', 'admin_users_citizen_pdf_exported')->sole();
        $this->assertSame(['scope' => 'date', 'date' => '2026-12-09'], $audit->new_values['filters']);
    }

    #[TestWith([['format' => 'pdf', 'scope' => 'date'], 'date', 'Choose a creation date.'])]
    #[TestWith([['format' => 'xlsx', 'scope' => 'date', 'date' => '2026-02-30'], 'date', 'Enter a valid creation date.'])]
    #[TestWith([['format' => 'pdf', 'scope' => 'unknown'], 'scope', 'Choose All Citizens, All Registered Accounts, or Selected Date.'])]
    #[TestWith([['format' => 'csv', 'scope' => 'all'], 'format', null])]
    public function test_citizen_export_validates_the_selection(array $selection, string $field, ?string $message): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->getJson(route('admin.exports.show', ['module' => 'citizen-accounts'] + $selection))
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        if ($message !== null) {
            $response->assertJsonPath('errors.'.$field.'.0', $message);
        }
        $this->assertDatabaseMissing('audit_logs', ['action' => 'admin_users_citizen_pdf_exported']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'admin_users_citizen_xlsx_exported']);
    }

    public function test_staff_with_directory_access_cannot_see_or_use_the_citizen_export(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['users.view']]);
        $this->actingAs($staff)->get(route('admin.users.index'))
            ->assertOk()->assertDontSee('citizenExportModal');
        $this->getJson(route('admin.exports.show', ['module' => 'citizen-accounts', 'format' => 'xlsx', 'scope' => 'all']))
            ->assertForbidden();
    }

    public function test_admin_sees_both_citizen_export_formats(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.users.index', ['users_date' => '2026-12-09']))
            ->assertOk()
            ->assertSee('data-modal-open="citizenExportModal"', false)
            ->assertSee('Excel (.xlsx)')
            ->assertSee('All Citizens')
            ->assertSee('All Registered Accounts')
            ->assertSee('Selected Date')
            ->assertSee('value="date" selected', false)
            ->assertSee('value="2026-12-09"', false);
    }

    public function test_overlapping_citizen_export_requests_return_a_conflict(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lock = Cache::lock('citizen-accounts-export:'.$admin->getKey(), 300);
        $this->assertTrue($lock->get());

        try {
            $this->actingAs($admin)->getJson(route('admin.exports.show', [
                'module' => 'citizen-accounts', 'format' => 'pdf', 'scope' => 'all',
            ]))->assertConflict();
        } finally {
            $lock->release();
        }
    }

    public function test_citizen_export_failure_is_audited_and_returns_a_friendly_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->mock(CitizenWorkbook::class)->shouldReceive('write')
            ->once()->andThrow(new RuntimeException('Temporary workbook failure'));

        $this->actingAs($admin)->getJson(route('admin.exports.show', [
            'module' => 'citizen-accounts', 'format' => 'xlsx', 'scope' => 'all',
        ]))->assertInternalServerError()
            ->assertExactJson(['message' => 'The export could not be prepared. Please try again.']);

        $audit = AuditLog::query()->where('action', 'admin_users_citizen_export_failed')->sole();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame('failed', $audit->outcome);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'admin_users_citizen_xlsx_exported']);
    }
}
