<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdatePermitControllerTest extends TestCase
{
    use RefreshDatabase;

    public static function editableStatuses(): array
    {
        return [
            'pending' => [ServiceRequest::PENDING],
            'processing' => [ServiceRequest::PROCESSING],
            'resubmission required' => [ServiceRequest::RESUBMISSION_REQUIRED],
        ];
    }

    #[DataProvider('editableStatuses')]
    public function test_staff_edits_only_application_copy_and_keeps_encrypted_history(string $status): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.update'],
        ]);
        $processor = User::factory()->create(['role' => 'staff']);
        $citizen = User::factory()->create([
            'role' => 'citizen',
            'name' => 'Verified Citizen Account',
            'phone' => '+639171000000',
        ]);
        $profile = $citizen->citizenProfile()->create([
            'date_of_birth' => '1990-01-01',
            'gender' => 'Female',
            'civil_status' => 'Single',
            'nationality' => 'Filipino',
            'place_of_birth' => 'Antipolo',
            'barangay' => 'San Luis',
            'city_municipality' => 'Antipolo',
            'province' => 'Rizal',
            'zip_code' => '1870',
            'address' => 'Verified profile address',
            'occupation' => 'Verified profile occupation',
        ]);
        $application = ServiceRequest::factory()->for($citizen, 'user')->create([
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE,
            'applicant_name' => 'Original Application Name',
            'age' => 28,
            'civil_status' => 'Single',
            'address' => 'Original application address',
            'contact_number' => '+639171111111',
            'purpose' => 'Employment',
            'details' => ['resident_since' => 2010],
            'status' => $status,
            'processed_by' => $processor->id,
            'processed_at' => '2025-03-04 10:11:12',
            'reference_number' => 'BRGY-EDIT-0001',
            'created_at' => '2025-03-04 10:11:12',
        ]);
        $document = $application->documents()->create([
            'requirement_key' => 'valid_id',
            'label' => 'Valid ID',
            'disk' => 'supabase',
            'path' => 'permit-documents/original-id.jpg',
            'original_name' => 'original-id.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 128,
        ]);

        $this->actingAs($staff)
            ->from(route('admin.permits.show', $application))
            ->patch(route('admin.permits.update', $application), [
                'reason' => 'The citizen requested corrections to the application.',
                'fields' => [
                    'applicant_name' => 'Corrected Application Name',
                    'age' => '29',
                    'civil_status' => 'Married',
                    'address' => 'Corrected application address',
                    'contact_number' => '+639172222222',
                    'purpose' => 'Business',
                ],
            ])
            ->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHas('success', 'Permit application updated.');

        $updated = $application->fresh();
        $this->assertSame($citizen->id, $updated->user_id);
        $this->assertSame($status, $updated->status);
        $this->assertSame($processor->id, $updated->processed_by);
        $this->assertSame('2025-03-04 10:11:12', $updated->processed_at->format('Y-m-d H:i:s'));
        $this->assertSame('BRGY-EDIT-0001', $updated->reference_number);
        $this->assertSame('Corrected Application Name', $updated->applicant_name);
        $this->assertSame(29, $updated->age);
        $this->assertSame('Married', $updated->civil_status);
        $this->assertSame('Corrected application address', $updated->address);
        $this->assertSame('+639172222222', $updated->contact_number);
        $this->assertSame('Business', $updated->purpose);
        $this->assertSame([
            'resident_since' => 2010,
            'contact_number' => '+639172222222',
            'purpose' => 'Business',
        ], $updated->details);

        $citizen->refresh();
        $this->assertSame('Verified Citizen Account', $citizen->name);
        $this->assertSame('+639171000000', $citizen->phone);
        $this->assertSame('Verified profile address', $profile->fresh()->address);
        $this->assertSame('Verified profile occupation', $profile->fresh()->occupation);
        $this->assertModelExists($document->fresh());
        $this->assertSame('permit-documents/original-id.jpg', $document->fresh()->path);

        $history = DB::table('permit_edit_history')->sole();
        $this->assertSame($staff->id, $history->actor_id);
        $changes = json_decode(Crypt::decryptString($history->encrypted_changes), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([
            'before' => [
                'applicant_name' => 'Original Application Name',
                'age' => 28,
                'civil_status' => 'Single',
                'address' => 'Original application address',
                'contact_number' => '+639171111111',
                'purpose' => 'Employment',
            ],
            'after' => [
                'applicant_name' => 'Corrected Application Name',
                'age' => '29',
                'civil_status' => 'Married',
                'address' => 'Corrected application address',
                'contact_number' => '+639172222222',
                'purpose' => 'Business',
            ],
            'reason' => 'The citizen requested corrections to the application.',
        ], $changes);

        $auditEntries = AuditLog::query()
            ->where('subject_id', (string) $application->id)
            ->get()
            ->map(fn (AuditLog $entry): string => json_encode([
                $entry->old_values,
                $entry->new_values,
            ], JSON_THROW_ON_ERROR))
            ->implode("\n");
        $this->assertStringNotContainsString('Original Application Name', $auditEntries);
        $this->assertStringNotContainsString('Corrected Application Name', $auditEntries);
        $this->assertStringNotContainsString('Corrected application address', $auditEntries);
        $this->assertStringNotContainsString('+639172222222', $auditEntries);
    }

    public function test_staff_cannot_update_fields_outside_the_application_allowlist(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'permissions' => ['permits.review', 'permits.update'],
        ]);
        $citizen = User::factory()->create(['role' => 'citizen']);
        $otherCitizen = User::factory()->create(['role' => 'citizen']);
        $application = ServiceRequest::factory()->for($citizen, 'user')->create();

        $this->actingAs($staff)
            ->from(route('admin.permits.show', $application))
            ->patch(route('admin.permits.update', $application), [
                'reason' => 'Attempted unrelated account change.',
                'fields' => ['user_id' => $otherCitizen->id],
            ])
            ->assertRedirect(route('admin.permits.show', $application))
            ->assertSessionHasErrors('fields');

        $this->assertSame($citizen->id, $application->fresh()->user_id);
        $this->assertDatabaseCount('permit_edit_history', 0);
    }
}
