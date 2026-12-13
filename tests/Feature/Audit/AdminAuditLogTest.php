<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\IssuedDocument;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\StartsPermitReview;
use Tests\TestCase;

/** Covers audit record creation and the admin audit-log view. */
class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;
    use StartsPermitReview;

    /** Check service request edits are stored and readable in the filtered log. */
    public function test_admin_can_filter_a_service_request_change(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $application = $this->createServiceRequest();
        $this->actingAs($admin);

        $application->update(['status' => ServiceRequest::PROCESSING]);
        $updatedLog = AuditLog::query()->where('action', 'status_changed')->firstOrFail();

        $this->assertSame('pending', $updatedLog->old_values['status']);
        $this->assertSame('processing', $updatedLog->new_values['status']);
        $this->get(route('admin.audit-logs.sections.table', [
            'user_id' => $admin->id,
            'action' => 'status_changed',
            'date' => now()->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('Status Changed')
            ->assertSee('Status: pending -> processing');
    }

    public function test_audit_search_filters_records_across_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (range(0, 10) as $index) {
            AuditLog::create([
                'user_id' => $admin->id,
                'user_role' => 'admin',
                'action' => 'needle.audit_event',
                'subject_type' => ServiceRequest::class,
                'subject_id' => (string) (100 + $index),
                'created_at' => now()->subMinutes($index),
            ]);
        }

        AuditLog::create([
            'user_id' => $admin->id,
            'user_role' => 'admin',
            'action' => 'unrelated.event',
            'subject_type' => ServiceRequest::class,
            'subject_id' => '999',
            'created_at' => now()->addMinute(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.audit-logs.sections.table', [
            'search' => 'needle',
            'per_page' => 10,
        ]));

        $response->assertOk()
            ->assertSee('Needle Audit Event')
            ->assertViewHas('logs', fn ($logs): bool => $logs->total() === 11)
            ->assertDontSee('Service Request #999')
            ->assertSee('data-table-key="audit-logs"', false)
            ->assertSee('placeholder="Search actor, action, or affected record"', false)
            ->assertSee('data-audit-download-menu', false)
            ->assertSee('Download')
            ->assertSee('PDF')
            ->assertSee('Reset filters')
            ->assertSee('aria-label="Pagination"', false)
            ->assertSee('name="search"', false)
            ->assertSee('search=needle')
            ->assertSee('Next page', false);
    }

    public function test_audit_logger_keeps_actor_snapshots_and_utc_event_time(): void
    {
        $admin = User::factory()->create(['name' => 'Avery Santos', 'role' => 'admin']);
        $application = $this->createServiceRequest();

        $this->actingAs($admin);
        $log = app(AuditLogger::class)->log('service_request_reviewed', $application, newValues: [
            'result' => 'confirmed',
        ]);

        $this->assertSame((string) $admin->id, $log->actor_reference);
        $this->assertSame('Avery Santos', $log->actor_name);
        $this->assertSame('admin', $log->user_role);
        $this->assertSame('user', $log->actor_type);
        $this->assertSame('success', $log->outcome);
        $this->assertLessThanOrEqual(2, abs($log->created_at->utc()->diffInSeconds($log->occurred_at_utc->utc())));
    }

    public function test_permit_detail_shows_processing_history_from_existing_audit_events(): void
    {
        $admin = User::factory()->create(['name' => 'Review Staff', 'role' => 'admin']);
        $application = $this->createServiceRequest();
        $this->startReview($admin, $application);

        $this->actingAs($admin)
            ->get(route('admin.permits.show', $application))
            ->assertOk()
            ->assertSee('Processing history')
            ->assertSee('Review Staff')
            ->assertSee('Status Changed');
    }

    public function test_category_search_role_outcome_and_pht_date_filters_are_combined_server_side(): void
    {
        $admin = User::factory()->create(['name' => 'Jordan Admin', 'role' => 'admin']);
        $application = $this->createServiceRequest();
        $log = AuditLog::create([
            'user_id' => $admin->id,
            'user_role' => 'admin',
            'actor_reference' => (string) $admin->id,
            'actor_name' => 'Jordan Admin',
            'actor_type' => 'user',
            'action' => 'service_requests.reviewed',
            'outcome' => 'success',
            'subject_type' => ServiceRequest::class,
            'subject_id' => (string) $application->id,
            'new_values' => ['reference_number' => 'PERMIT-SEARCH-42'],
            'created_at' => now('Asia/Manila')->setTime(9, 35, 24),
            'occurred_at_utc' => now('Asia/Manila')->setTime(9, 35, 24)->utc(),
        ]);
        $this->assertSame('09:35:24', $log->displayTimestamp()->format('H:i:s'));
        $this->assertSame('09:35:24', $log->fresh()->displayTimestamp()->format('H:i:s'));

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.sections.table', [
                'category' => 'service-requests',
                'user_role' => 'admin',
                'outcome' => 'success',
                'from' => now('Asia/Manila')->toDateString(),
                'to' => now('Asia/Manila')->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Jordan Admin')
            ->assertSee('Service Requests')
            ->assertSee('9:35:24 AM (PHT)');
    }

    public function test_audit_log_full_page_fallback_renders_records_and_preserves_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (range(0, 10) as $index) {
            AuditLog::create([
                'user_id' => $admin->id,
                'user_role' => 'admin',
                'action' => 'status_changed',
                'subject_type' => ServiceRequest::class,
                'subject_id' => (string) (200 + $index),
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'processing'],
                'created_at' => now()->subMinutes($index),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['full' => 1, 'per_page' => 10]))
            ->assertOk()
            ->assertSee('Audit Logs')
            ->assertSee('User')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertSee('<noscript>', false)
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.audit-logs.index', ['full' => 1, 'per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }

    /** Check issued document records use the same audit observer. */
    public function test_issued_document_creation_is_recorded(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $application = $this->createServiceRequest();
        $this->actingAs($admin);

        IssuedDocument::create([
            'service_request_id' => $application->id,
            'document_uuid' => 'f77a90b9-7abf-4d4a-9b76-7f58597ce6f7',
            'document_number' => 'PERMIT-TEST-1',
            'disk' => 'local',
            'file_path' => 'issued-documents/permit.pdf',
            'file_hash' => str_repeat('a', 64),
            'issued_at' => now(),
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'issued_documents.created',
            'subject_type' => IssuedDocument::class,
        ]);
    }

    /** Make the legacy request record used by audit tests. */
    private function createServiceRequest(): ServiceRequest
    {
        return ServiceRequest::create([
            'user_id' => User::factory()->create(['role' => 'citizen'])->id,
            'reference_number' => 'BRGY-20261105-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Jamie Citizen',
            'address' => 'Barangay San Luis',
            'age' => 28,
            'purpose' => 'Employment',
            'status' => ServiceRequest::PENDING,
        ]);
    }
}
