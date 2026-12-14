<?php

namespace Tests\Feature\Permit;

use App\Models\AuditLog;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentIssuer;
use App\Support\SyncVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Action-capable reviewers can process pending requests, while view-only reviewers remain read-only. */
class ProcessingStatusTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Support\WithWaivedFee;

    private function makeRequest(string $status = ServiceRequest::PENDING): ServiceRequest
    {
        $citizen = User::factory()->create(['role' => 'citizen']);

        return ServiceRequest::create([
            'user_id' => $citizen->id,
            'reference_number' => 'BRGY-TEST-'.random_int(1000, 9999),
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Carlo Mamaril',
            'address' => 'Barangay San Luis, Antipolo City',
            'age' => 22,
            'purpose' => 'Employment',
            'status' => $status,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_live_sync_versions_track_committed_writes_and_ignore_unchanged_saves(): void
    {
        $application = $this->makeRequest();
        $citizen = User::findOrFail($application->user_id);
        $otherCitizen = User::factory()->create(['role' => 'citizen']);
        $admin = $this->admin();
        $versions = fn () => [
            SyncVersion::current($admin->id, 'admin'),
            SyncVersion::current($citizen->id, 'citizen'),
            SyncVersion::current($otherCitizen->id, 'citizen'),
        ];
        $before = $versions();

        $application->save();
        $this->travel(1)->seconds();
        $application->touch();
        $this->travelBack();
        $this->assertSame($before, $versions());

        $connection = $application->getConnection();
        $connection->beginTransaction();
        try {
            $application->update(['purpose' => 'Rolled-back purpose']);
            $this->assertSame($before, $versions());
        } finally {
            $connection->rollBack();
        }
        $this->assertSame($before, $versions());

        $connection->transaction(function () use ($application, $before, $versions): void {
            $application->update(['purpose' => 'Committed purpose']);
            $this->assertSame($before, $versions());
        });
        $afterApplication = $versions();
        $this->assertNotSame($before[0], $afterApplication[0]);
        $this->assertNotSame($before[1], $afterApplication[1]);
        $this->assertSame($before[2], $afterApplication[2]);

        $connection->transaction(function () use ($citizen, $afterApplication, $versions): void {
            $citizen->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'sync-test',
                'data' => ['message' => 'New notification'],
            ]);
            $this->assertSame($afterApplication, $versions());
        });
        $afterNotification = $versions();
        $this->assertNotSame($afterApplication[0], $afterNotification[0]);
        $this->assertNotSame($afterApplication[1], $afterNotification[1]);
        $this->assertSame($afterApplication[2], $afterNotification[2]);
    }

    /** Opens the review page as an admin. */
    private function openAsAdmin(ServiceRequest $application): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.permits.show', $application))
            ->assertOk();
    }

    public function test_viewing_refreshing_and_searching_pending_requests_are_read_only(): void
    {
        $application = $this->makeRequest();
        $admin = $this->admin();
        $auditCount = AuditLog::query()->forSubject($application)->count();

        $this->actingAs($admin)
            ->get(route('admin.permits.show', $application))
            ->assertOk()
            ->assertSee('Start Review');
        $this->get(route('admin.permits.show', $application).'?search='.$application->reference_number)->assertOk();

        $this->assertSame(ServiceRequest::PENDING, $application->fresh()->status);
        $this->assertNull($application->fresh()->processed_by);
        $this->assertNull($application->fresh()->processed_at);
        $this->assertSame($auditCount, AuditLog::query()->forSubject($application)->count());
    }

    public function test_start_review_assigns_actor_and_timestamp_and_duplicate_start_does_not_overwrite(): void
    {
        $application = $this->makeRequest();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.permits.start-review', $application))
            ->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success');
        $startedAt = $application->fresh()->processed_at;

        $this->post(route('admin.permits.start-review', $application))
            ->assertSessionHas('error');

        $this->assertSame(ServiceRequest::PROCESSING, $application->fresh()->status);
        $this->assertSame($admin->id, $application->fresh()->processed_by);
        $this->assertEquals($startedAt, $application->fresh()->processed_at);
        $this->assertDatabaseHas('audit_logs', [
            'subject_type' => ServiceRequest::class,
            'subject_id' => (string) $application->id,
            'action' => 'status_changed',
            'user_id' => $admin->id,
            'actor_reference' => (string) $admin->id,
            'outcome' => 'success',
        ]);
    }

    public function test_opening_a_processing_request_again_changes_nothing(): void
    {
        $application = $this->makeRequest(ServiceRequest::PROCESSING);

        $this->openAsAdmin($application);

        $this->assertSame(ServiceRequest::PROCESSING, $application->fresh()->status);
    }

    public function test_opening_an_approved_request_does_not_change_its_status(): void
    {
        $application = $this->makeRequest(ServiceRequest::APPROVED);

        $this->openAsAdmin($application);

        $this->assertSame(ServiceRequest::APPROVED, $application->fresh()->status);
    }

    public function test_permit_management_pending_count_includes_processing_requests(): void
    {
        $this->makeRequest(ServiceRequest::PENDING);
        $this->makeRequest(ServiceRequest::PROCESSING);
        $this->makeRequest(ServiceRequest::APPROVED);

        $this->actingAs($this->admin())
            ->get(route('admin.permits.sections.stats'))
            ->assertOk()
            ->assertViewHas('counts', [
                'total' => 3,
                'pending' => 2,
                'processing' => 1,
                'completed' => 1,
            ]);
    }

    public function test_staff_with_reject_permission_can_reject_a_processing_request(): void
    {
        $application = $this->makeRequest();
        $citizen = $application->user;
        $initialVersion = $this->actingAs($citizen)
            ->getJson(route('sync.version', ['scope' => 'citizen']))
            ->assertOk()
            ->json('version');
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.reject'],
        ]);
        Notification::fake();

        $this->actingAs($staff)
            ->post(route('admin.permits.start-review', $application))
            ->assertSessionHas('success');

        $reviewStartedAt = $application->fresh()->processed_at;

        $this->post(route('admin.permits.reject', $application), ['rejection_reason' => 'Documents are unreadable.'])
            ->assertRedirect();

        $this->assertSame(ServiceRequest::REJECTED, $application->fresh()->status);
        $this->assertSame($staff->id, $application->fresh()->processed_by);
        $this->assertEquals($reviewStartedAt, $application->fresh()->processed_at);

        $this->post(route('admin.permits.reject', $application), ['rejection_reason' => 'Another conflicting decision.'])
            ->assertSessionHas('error');
        $this->assertSame(ServiceRequest::REJECTED, $application->fresh()->status);

        $updatedVersion = $this->actingAs($citizen)
            ->getJson(route('sync.version', ['scope' => 'citizen']))
            ->assertOk()
            ->json('version');
        $this->assertNotSame($initialVersion, $updatedVersion);
    }

    public function test_processing_actions_require_the_assigned_reviewer_or_an_admin(): void
    {
        $application = $this->makeRequest(ServiceRequest::PROCESSING);
        $assigned = User::factory()->create(['role' => 'staff', 'permissions' => ['permits.review', 'permits.reject']]);
        $other = User::factory()->create(['role' => 'staff', 'permissions' => ['permits.review', 'permits.reject']]);
        $application->update(['processed_by' => $assigned->id, 'processed_at' => now()->subMinute()]);

        $this->actingAs($other)->post(route('admin.permits.reject', $application), ['rejection_reason' => 'Documents are unreadable.'])
            ->assertSessionHas('error');
        $this->assertSame(ServiceRequest::PROCESSING, $application->fresh()->status);
    }

    public function test_admin_can_reassign_a_processing_request_without_resetting_review_start(): void
    {
        $application = $this->makeRequest(ServiceRequest::PROCESSING);
        $oldReviewer = User::factory()->create(['role' => 'staff', 'permissions' => ['permits.review']]);
        $newReviewer = User::factory()->create(['role' => 'staff', 'permissions' => ['permits.review']]);
        $startedAt = now()->subMinutes(10)->startOfSecond();
        $application->update(['processed_by' => $oldReviewer->id, 'processed_at' => $startedAt]);
        $resident = User::factory()->create(['role' => 'citizen']);

        $this->actingAs($this->admin())
            ->patch(route('admin.permits.reassign-reviewer', $application), ['reviewer_id' => $resident->id])
            ->assertSessionHasErrors('reviewer_id');

        $this->patch(route('admin.permits.reassign-reviewer', $application), ['reviewer_id' => $newReviewer->id])
            ->assertSessionHas('success');

        $this->assertSame(ServiceRequest::PROCESSING, $application->fresh()->status);
        $this->assertSame($newReviewer->id, $application->fresh()->processed_by);
        $this->assertEquals($startedAt, $application->fresh()->processed_at);
    }

    public function test_a_processing_request_can_be_approved_and_issued(): void
    {
        Storage::fake('supabase');
        $application = $this->makeRequest(ServiceRequest::PROCESSING);

        $this->waiveFixtureFee($application);
        $document = app(DocumentIssuer::class)->issue($application);

        $this->assertSame(ServiceRequest::APPROVED, $application->fresh()->status);
        $this->assertTrue(Storage::disk('supabase')->exists($document->file_path));
    }

    public function test_approval_action_records_the_admin_who_processed_the_request(): void
    {
        Storage::fake('supabase');
        Queue::fake();
        Notification::fake();
        $application = $this->makeRequest();
        $citizen = $application->user;
        $initialVersion = $this->actingAs($citizen)
            ->getJson(route('sync.version', ['scope' => 'citizen']))
            ->assertOk()
            ->json('version');
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.permits.start-review', $application))
            ->assertSessionHas('success');
        $reviewStartedAt = $application->fresh()->processed_at;

        $this->waiveFixtureFee($application);
        $this->post(route('admin.permits.approve', $application), [
            'expires_at' => now()->addMonth()->toDateString(),
        ])
            ->assertRedirect(route('admin.permits.show', $application));

        $this->assertSame(ServiceRequest::APPROVED, $application->fresh()->status);
        $this->assertSame($admin->id, $application->fresh()->processed_by);
        $this->assertEquals($reviewStartedAt, $application->fresh()->processed_at);

        $updatedVersion = $this->actingAs($citizen)
            ->getJson(route('sync.version', ['scope' => 'citizen']))
            ->assertOk()
            ->json('version');
        $this->assertNotSame($initialVersion, $updatedVersion);
    }
}
