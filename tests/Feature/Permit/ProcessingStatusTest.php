<?php

namespace Tests\Feature\Permit;

use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Action-capable reviewers can process pending requests, while view-only reviewers remain read-only. */
class ProcessingStatusTest extends TestCase
{
    use RefreshDatabase;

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

    /** Opens the review page as an admin. */
    private function openAsAdmin(ServiceRequest $application): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.permits.show', $application))
            ->assertOk();
    }

    public function test_admin_opening_a_pending_request_marks_it_processing(): void
    {
        $application = $this->makeRequest();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.permits.show', $application))
            ->assertOk();

        $this->assertSame(ServiceRequest::PROCESSING, $application->fresh()->status);
        $this->assertSame($admin->id, $application->fresh()->processed_by);
        $this->assertNotNull($application->fresh()->processed_at);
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
        $application = $this->makeRequest(ServiceRequest::PROCESSING);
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
            ->post(route('admin.permits.reject', $application), ['rejection_reason' => 'Documents are unreadable.'])
            ->assertRedirect();

        $this->assertSame(ServiceRequest::REJECTED, $application->fresh()->status);
        $this->assertSame($staff->id, $application->fresh()->processed_by);
        $this->assertNotNull($application->fresh()->processed_at);

        $updatedVersion = $this->actingAs($citizen)
            ->getJson(route('sync.version', ['scope' => 'citizen']))
            ->assertOk()
            ->json('version');
        $this->assertNotSame($initialVersion, $updatedVersion);
    }

    public function test_a_processing_request_can_be_approved_and_issued(): void
    {
        Storage::fake('supabase');
        $application = $this->makeRequest(ServiceRequest::PROCESSING);

        $document = app(DocumentIssuer::class)->issue($application);

        $this->assertSame(ServiceRequest::APPROVED, $application->fresh()->status);
        $this->assertTrue(Storage::disk('supabase')->exists($document->file_path));
    }

    public function test_approval_action_records_the_admin_who_processed_the_request(): void
    {
        Storage::fake('supabase');
        Queue::fake();
        Notification::fake();
        $application = $this->makeRequest(ServiceRequest::PROCESSING);
        $citizen = $application->user;
        $initialVersion = $this->actingAs($citizen)
            ->getJson(route('sync.version', ['scope' => 'citizen']))
            ->assertOk()
            ->json('version');
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.permits.approve', $application), [
                'expires_at' => now()->addMonth()->toDateString(),
            ])
            ->assertRedirect(route('admin.permits.show', $application));

        $this->assertSame(ServiceRequest::APPROVED, $application->fresh()->status);
        $this->assertSame($admin->id, $application->fresh()->processed_by);
        $this->assertNotNull($application->fresh()->processed_at);

        $updatedVersion = $this->actingAs($citizen)
            ->getJson(route('sync.version', ['scope' => 'citizen']))
            ->assertOk()
            ->json('version');
        $this->assertNotSame($initialVersion, $updatedVersion);
    }
}
