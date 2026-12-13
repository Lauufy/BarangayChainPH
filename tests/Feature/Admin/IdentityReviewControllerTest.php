<?php

namespace Tests\Feature\Admin;

use App\Models\IdentityVerification;
use App\Models\User;
use App\Notifications\CitizenSubmissionReceived;
use App\Notifications\IdentityVerificationReviewed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IdentityReviewControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_review_full_page_fallback_renders_sections_and_pagination(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['identity.review'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        IdentityVerification::factory()->count(11)->for($citizen)->create();

        $this->actingAs($staff)
            ->get(route('admin.identity-verification.index', ['full' => 1, 'per_page' => 10]))
            ->assertOk()
            ->assertSee('Pending Reviews')
            ->assertSee('Citizen')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.identity-verification.index', ['full' => 1, 'per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_view_only_staff_can_review_but_cannot_render_identity_action_controls(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['identity.review'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $verification = IdentityVerification::factory()->for($citizen)->create();

        $this->actingAs($staff)
            ->get(route('admin.identity-verification.show', $verification))
            ->assertOk()
            ->assertSee('Pending Review')
            ->assertDontSee('action="'.route('admin.identity-verification.resubmission', $verification).'"', false)
            ->assertDontSee('action="'.route('admin.identity-verification.approve', $verification).'"', false)
            ->assertDontSee('id="approve-btn"', false)
            ->assertDontSee('id="open-corrections"', false);
    }

    public function test_requested_evidence_is_replaced_on_the_same_application_and_cleaned_after_approval(): void
    {
        Storage::fake('supabase');
        Notification::fake();
        $this->freezeTime();

        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['identity.review', 'identity.resubmission', 'identity.approve'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $citizen->citizenProfile()->create([
            'date_of_birth' => '1990-01-01',
            'gender' => 'Female',
            'civil_status' => 'Single',
            'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo',
            'barangay' => 'San Luis',
            'city_municipality' => 'Antipolo',
            'province' => 'Rizal',
            'zip_code' => '1870',
        ]);
        $oldFront = "identity-documents/{$citizen->id}/original-front.jpg";
        $back = "identity-documents/{$citizen->id}/back.jpg";
        $selfie = "identity-selfies/{$citizen->id}/selfie.jpg";
        foreach ([$oldFront, $back, $selfie] as $path) {
            Storage::disk('supabase')->put($path, 'private evidence');
        }
        $verification = $citizen->identityVerifications()->create([
            'status' => IdentityVerification::PENDING,
            'document_type' => 'Philippine National ID',
            'document_path' => $oldFront,
            'document_back_key' => $back,
            'selfie_path' => $selfie,
            'submitted_at' => now(),
        ]);

        $this->actingAs($staff)
            ->post(route('admin.identity-verification.resubmission', $verification), [
                'reason' => 'The front of the ID is unclear.',
                'items' => ['document_path'],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'The citizen has been asked to replace the selected evidence.');

        $requested = $verification->fresh();
        $this->assertSame(IdentityVerification::RESUBMISSION_REQUIRED, $requested->status);
        $this->assertSame('The front of the ID is unclear.', $requested->revision_history[0]['reason']);
        $this->assertSame(['document_path'], $requested->revision_history[0]['items']);
        $this->assertSame($staff->id, $requested->revision_history[0]['requested_by']);
        $this->assertSame(now()->toISOString(), $requested->revision_history[0]['requested_at']);
        Notification::assertSentTo($citizen, CitizenSubmissionReceived::class);

        $this->actingAs($staff)
            ->get(route('admin.identity-verification.show', $verification))
            ->assertOk()
            ->assertSee('Resubmission required');
        $this->post(route('admin.identity-verification.resubmission', $verification), [
            'reason' => 'A second replacement request.',
            'items' => ['document_path'],
        ])->assertStatus(409);
        $this->actingAs($citizen)
            ->get(route('citizen.identity-verification'))
            ->assertOk()
            ->assertSee('Identity resubmission required')
            ->assertSee('The front of the ID is unclear.');
        $serviceRoute = route('citizen.'.array_key_first(config('barangay_services.services')));
        $this->get($serviceRoute)
            ->assertRedirect(route('citizen.identity-verification'));

        $this->post(route('citizen.identity-verification.resubmit', $verification), [
            'files' => ['document_path' => UploadedFile::fake()->image('replacement-front.jpg')],
        ])->assertRedirect();

        $resubmitted = $verification->fresh();
        $replacement = $resubmitted->document_path;
        $this->assertSame($verification->id, $resubmitted->id);
        $this->assertSame(IdentityVerification::PENDING, $resubmitted->status);
        $this->assertNotSame($oldFront, $replacement);
        $this->assertSame($back, $resubmitted->document_back_key);
        $this->assertSame($selfie, $resubmitted->selfie_path);
        $this->assertSame($oldFront, $resubmitted->revision_history[0]['previous_files']['document_path']);
        $this->assertArrayHasKey('resubmitted_at', $resubmitted->revision_history[0]);
        Storage::disk('supabase')->assertExists($oldFront);
        Storage::disk('supabase')->assertExists($replacement);
        Storage::disk('supabase')->assertExists($back);
        Storage::disk('supabase')->assertExists($selfie);
        $this->actingAs($staff)
            ->get(route('admin.identity-verification.show', $verification))
            ->assertOk()
            ->assertSee('Earlier Front of ID')
            ->assertSee('Pending Review');
        $this->actingAs($citizen)->get($serviceRoute)
            ->assertRedirect(route('citizen.identity-verification'));

        $this->actingAs($staff)
            ->post(route('admin.identity-verification.approve', $verification))
            ->assertRedirect(route('admin.identity-verification.index'))
            ->assertSessionHas('success', 'The application was verified.');

        $verified = $verification->fresh();
        $this->assertSame(IdentityVerification::VERIFIED, $verified->status);
        $this->assertSame($staff->id, $verified->reviewed_by);
        $this->assertSame('The front of the ID is unclear.', $verified->revision_history[0]['reason']);
        $this->assertSame(['document_path'], $verified->revision_history[0]['items']);
        $this->assertSame([], $verified->revision_history[0]['previous_files']);
        $this->assertSame($selfie, $verified->selfie_path);
        $this->assertNull($verified->document_path);
        $this->assertNull($verified->document_back_key);
        Storage::disk('supabase')->assertMissing($oldFront);
        Storage::disk('supabase')->assertMissing($replacement);
        Storage::disk('supabase')->assertMissing($back);
        Storage::disk('supabase')->assertExists($selfie);
        Notification::assertSentTo($citizen, IdentityVerificationReviewed::class);
        $citizen->refresh();
        $this->actingAs($citizen)->get($serviceRoute)->assertOk();
    }

    public function test_failed_approval_cleanup_can_be_retried_from_the_review_page(): void
    {
        config(['filesystems.disks.identity-review-retry' => ['driver' => 'local']]);
        $storage = Storage::fake('identity-review-retry');
        Storage::set('supabase', $storage);
        Notification::fake();

        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['identity.review', 'identity.approve'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $document = "identity-documents/{$citizen->id}/front.jpg";
        $superseded = "identity-documents/{$citizen->id}/superseded-front.jpg";
        $selfie = "identity-selfies/{$citizen->id}/selfie.jpg";
        $storage->put($document, 'identity document');
        $storage->put($superseded, 'superseded identity document');
        $storage->put($selfie, 'selfie');
        $verification = $citizen->identityVerifications()->create([
            'status' => IdentityVerification::PENDING,
            'document_type' => 'Philippine National ID',
            'document_path' => $document,
            'selfie_path' => $selfie,
            'submitted_at' => now(),
        ]);
        $verification->forceFill(['revision_history' => [[
            'reason' => 'The original front image was unclear.',
            'items' => ['document_path'],
            'requested_by' => $staff->id,
            'requested_at' => now()->toISOString(),
            'previous_files' => ['document_path' => $superseded],
        ]]])->save();

        $disk = \Mockery::mock($storage)->makePartial();
        $disk->shouldReceive('delete')
            ->once()
            ->with($superseded)
            ->andReturn(false);
        $disk->shouldReceive('delete')
            ->once()
            ->with($document)
            ->andReturn(false);
        $disk->shouldReceive('delete')
            ->once()
            ->with($superseded)
            ->andReturnUsing(fn (string $file): bool => $storage->delete($file));
        $disk->shouldReceive('delete')
            ->once()
            ->with($document)
            ->andReturnUsing(fn (string $file): bool => $storage->delete($file));
        Storage::shouldReceive('disk')
            ->with('supabase')
            ->andReturn($disk);

        $this->actingAs($staff)
            ->post(route('admin.identity-verification.approve', $verification))
            ->assertRedirect(route('admin.identity-verification.index'))
            ->assertSessionHas('error');

        $approved = $verification->fresh();
        $this->assertSame(IdentityVerification::VERIFIED, $approved->status);
        $this->assertSame($document, $approved->document_path);
        $this->assertSame($superseded, $approved->revision_history[0]['previous_files']['document_path']);
        $this->assertSame($selfie, $approved->selfie_path);
        $storage->assertExists($document);
        $storage->assertExists($superseded);

        $this->get(route('admin.identity-verification.show', $verification))
            ->assertOk()
            ->assertSee('Retry evidence cleanup');

        $this->post(route('admin.identity-verification.approve', $verification))
            ->assertRedirect(route('admin.identity-verification.index'))
            ->assertSessionHas('success', 'Evidence cleanup completed.');

        $cleaned = $verification->fresh();
        $this->assertNull($cleaned->document_path);
        $this->assertSame([], $cleaned->revision_history[0]['previous_files']);
        $this->assertSame($selfie, $cleaned->selfie_path);
        $storage->assertMissing($document);
        $storage->assertMissing($superseded);
        $storage->assertExists($selfie);
    }

    public function test_identity_review_only_offers_approval_and_resubmission(): void
    {
        Notification::fake();
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['identity.review', 'identity.approve', 'identity.resubmission', 'identity.reject'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $verification = IdentityVerification::factory()->for($citizen)->create();
        $reviewUrl = route('admin.identity-verification.show', $verification);

        $this->actingAs($staff)
            ->get($reviewUrl)
            ->assertOk()
            ->assertSee('action="'.route('admin.identity-verification.approve', $verification).'"', false)
            ->assertSee('action="'.route('admin.identity-verification.resubmission', $verification).'"', false)
            ->assertDontSee('id="open-reject"', false)
            ->assertDontSee('id="reject-dialog"', false);

        $this->post($reviewUrl.'/reject', [
            'rejection_reason' => 'The submitted identity document is unreadable.',
        ])->assertMethodNotAllowed();

        $this->assertSame(IdentityVerification::PENDING, $verification->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_previous_rejection_reason_remains_visible_to_reviewers(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['identity.review', 'identity.approve', 'identity.resubmission'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $verification = IdentityVerification::factory()->for($citizen)->create([
            'status' => IdentityVerification::REJECTED,
            'reviewed_by' => $staff->id,
            'reviewed_at' => now(),
            'rejection_reason' => 'The submitted identity document is unreadable.',
        ]);

        $this->actingAs($staff)
            ->get(route('admin.identity-verification.show', $verification))
            ->assertOk()
            ->assertSee('Application rejected')
            ->assertSee($verification->rejection_reason)
            ->assertDontSee('id="approve-btn"', false)
            ->assertDontSee('id="open-corrections"', false);
    }
}
