<?php

namespace Tests\Feature\Permit;

use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\PermitCorrectionsRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PermitResubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_and_correction_round_trip_preserves_reference_and_records_changes(): void
    {
        Notification::fake();
        Storage::fake('supabase');
        $application = ServiceRequest::factory()->create(['service_type' => ServiceRequest::CERTIFICATE_OF_RESIDENCY]);
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.resubmission'],
        ]);
        $application->update(['status' => ServiceRequest::PROCESSING, 'processed_by' => $staff->id, 'processed_at' => now()]);
        $owner = $application->user;
        $old = UploadedFile::fake()->image('proof.jpg', 10, 10);
        $path = $old->store('service-requirements', 'supabase');
        $document = $application->documents()->create([
            'requirement_key' => 'valid_id', 'label' => 'Government ID', 'disk' => 'supabase', 'path' => $path,
            'original_name' => 'proof.jpg', 'mime_type' => 'image/jpeg', 'size' => $old->getSize(),
        ]);
        $url = route('admin.permits.resubmission', $application);
        $this->actingAs($staff)->post($url)->assertSessionHasErrors('flags');
        $this->post($url, ['flags' => ['address']])->assertSessionHasErrors('notes.address');
        $this->get(route('admin.permits.show', $application))->assertSee('Request Resubmission');
        $this->post($url, [
            'flags' => ['address', 'file_valid_id'],
            'notes' => ['address' => 'Add the street number.', 'file_valid_id' => 'Upload a clearer photo.'],
            'message' => 'Please check both items.',
        ])->assertSessionHasNoErrors();
        $revision = $application->revisions()->sole();
        $edit = route('citizen.resubmissions.edit', [$application, 'revision' => $revision->id]);
        Notification::assertSentTo($owner, PermitCorrectionsRequested::class, function ($notice) use ($owner, $edit, $application) {
            $mail = $notice->toMail($owner);

            return $mail->actionUrl === $edit && str_contains(implode(' ', $mail->introLines), $application->reference_number)
                && str_contains(implode(' ', $mail->introLines), 'Upload a clearer photo.');
        });
        $this->assertSame(ServiceRequest::RESUBMISSION_REQUIRED, $application->fresh()->status);
        $this->actingAs(User::factory()->create(['role' => 'citizen']))->get($edit)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $submit = route('citizen.resubmissions.submit', $application);
        $this->post($submit)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Page not found');
        $this->actingAs($owner)->get($edit)->assertOk()->assertSee('Add the street number.');
        $payload = ['revision' => $revision->id, 'corrections' => ['address' => '14 Rizal Street', 'file_valid_id' => $old]];
        $this->post($submit, $payload)->assertSessionHasErrors('corrections.file_valid_id');
        $this->assertNotSame('14 Rizal Street', $application->fresh()->address);
        $payload['corrections']['file_valid_id'] = UploadedFile::fake()->image('proof.jpg', 30, 30);
        $this->post($submit, $payload)->assertSessionHasNoErrors()->assertRedirect(route('citizen.applications.show', $application));
        $this->assertSame(ServiceRequest::PENDING, $application->fresh()->status);
        $this->assertSame($application->reference_number, $application->fresh()->reference_number);
        $this->assertSame($application->address, $revision->fresh()->items['address']['old']);
        $this->assertSame('14 Rizal Street', $revision->fresh()->items['address']['new']);
        $this->assertSame($staff->id, $revision->requested_by);
        Storage::disk('supabase')->assertExists($document->fresh()->path);
        Storage::disk('supabase')->assertMissing($path);
        $this->get($edit)->assertRedirect(route('citizen.applications.show', $application));
        $this->actingAs($staff)->get(route('admin.permits.show', $application))->assertOk()->assertSee('14 Rizal Street')->assertSee('Resubmission history');
        $this->post(route('admin.permits.start-review', $application))->assertSessionHas('success');
        $this->post($url, ['flags' => ['address'], 'notes' => ['address' => 'Include the unit.']])->assertSessionHasNoErrors();
        $this->actingAs($owner)->get($edit)->assertRedirect();
        $this->post($submit, $payload)->assertRedirect()->assertSessionHas('warning');
        $this->assertSame(ServiceRequest::RESUBMISSION_REQUIRED, $application->fresh()->status);
    }

    public function test_contact_correction_uses_the_mobile_field_and_requires_a_different_valid_number(): void
    {
        Notification::fake();
        $application = ServiceRequest::factory()->create([
            'service_type' => ServiceRequest::CERTIFICATE_OF_RESIDENCY,
            'status' => ServiceRequest::PROCESSING,
            'contact_number' => '+639171234567',
            'details' => ['contact_number' => '+639171234567'],
        ]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.permits.resubmission', $application), [
                'flags' => ['contact_number'], 'notes' => ['contact_number' => 'Correct the contact number.'],
            ])->assertSessionHasNoErrors();

        $revision = $application->revisions()->sole();
        $this->actingAs($application->user)
            ->get(route('citizen.resubmissions.edit', [$application, 'revision' => $revision->id]))
            ->assertOk()
            ->assertSee('name="corrections[contact_number]"', false)
            ->assertSee('value="9171234567"', false)
            ->assertSee('data-ph-mobile=', false);

        $submit = route('citizen.resubmissions.submit', $application);
        foreach (['91912345678', '0917 123 4567'] as $number) {
            $this->post($submit, ['revision' => $revision->id, 'corrections' => ['contact_number' => $number]])
                ->assertSessionHasErrors('corrections.contact_number');
        }

        $this->post($submit, ['revision' => $revision->id, 'corrections' => ['contact_number' => '+63 919-123-4567']])
            ->assertSessionHasNoErrors();
        $this->assertSame('+639191234567', $application->fresh()->contact_number);
    }

    public function test_cedula_income_corrections_keep_the_exact_amount(): void
    {
        Notification::fake();
        $application = ServiceRequest::factory()->create([
            'service_type' => ServiceRequest::COMMUNITY_TAX_CERTIFICATE,
            'status' => ServiceRequest::PROCESSING,
            'details' => ['annual_income' => '7850.25'],
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.permits.resubmission', $application), [
            'flags' => ['annual_income'],
            'notes' => ['annual_income' => 'Correct the annual amount.'],
        ])->assertSessionHasNoErrors();

        $revision = $application->revisions()->sole();
        $this->actingAs($application->user)
            ->get(route('citizen.resubmissions.edit', [$application, 'revision' => $revision->id]))
            ->assertOk()->assertSee('type="number" value="7850.25"', false);
        $this->post(route('citizen.resubmissions.submit', $application), [
            'revision' => $revision->id,
            'corrections' => ['annual_income' => '8750.50'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('citizen.applications.show', $application));

        $this->assertSame('8750.50', $application->fresh()->details['annual_income']);
    }

    public function test_correction_mail_is_queued_and_queue_failure_preserves_the_decision(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $permit = ServiceRequest::factory()->create(['status' => ServiceRequest::PROCESSING]);
        $data = ['flags' => ['applicant_name'], 'notes' => ['applicant_name' => 'Correct the spelling of your surname.']];
        $this->actingAs($admin)->post(route('admin.permits.resubmission', $permit), $data)->assertSessionHasNoErrors();
        $link = route('citizen.resubmissions.edit', [$permit, 'revision' => $permit->revisions()->sole()->id]);
        foreach (['database', 'mail'] as $channel) {
            Queue::assertPushed(SendQueuedNotifications::class, function ($job) use ($permit, $link, $channel) {
                if (! $job->notification instanceof PermitCorrectionsRequested || $job->channels !== [$channel]) {
                    return false;
                }

                $queued = unserialize(serialize($job));
                if ($channel === 'mail') {
                    return $queued->notification->toMail($permit->user)->actionUrl === $link;
                }

                app()->call([$queued, 'handle']);

                return $permit->user->notifications()->sole()->data['url'] === $link;
            });
        }

        $otherPermit = ServiceRequest::factory()->create(['status' => ServiceRequest::PROCESSING]);
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Mail queue unavailable'));
        $this->post(route('admin.permits.resubmission', $otherPermit), $data)->assertSessionHasNoErrors();
        $this->assertSame(ServiceRequest::RESUBMISSION_REQUIRED, $otherPermit->fresh()->status);
        $this->assertSame($admin->id, $otherPermit->revisions()->sole()->requested_by);
    }

    public function test_only_flagged_changed_answers_can_be_submitted(): void
    {
        Notification::fake();
        $application = ServiceRequest::factory()->create(['status' => ServiceRequest::PROCESSING]);
        $url = route('admin.permits.resubmission', $application);
        $this->actingAs($application->user)->post($url)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]))->post($url)
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post($url, [
            'flags' => ['purpose'], 'notes' => ['purpose' => 'Specify the transaction.'],
        ])->assertSessionHasNoErrors();
        $revision = $application->revisions()->sole();
        $submit = route('citizen.resubmissions.submit', $application);
        $this->actingAs($application->user)->post($submit, [
            'revision' => $revision->id, 'corrections' => ['purpose' => $application->purpose],
        ])->assertSessionHasErrors('corrections.purpose');
        $this->post($submit, [
            'revision' => $revision->id, 'corrections' => ['purpose' => 'Employment', 'address' => 'Different'],
        ])->assertSessionHasErrors('corrections');
        $this->assertNull($revision->fresh()->submitted_at);
    }
}
