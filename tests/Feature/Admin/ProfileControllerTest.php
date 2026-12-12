<?php

namespace Tests\Feature\Admin;

use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\SupabaseStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Covers staff profile updates and Supabase photo storage. */
class ProfileControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_update_rejects_invalid_and_duplicate_numbers_and_clears_old_verification(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'phone' => '+639171234567',
            'phone_verified_at' => now(),
        ]);
        User::factory()->create(['phone' => '+639181234567']);
        $url = route('admin.profile.update');

        $this->actingAs($admin)->put($url, ['phone' => '91712345678'])->assertSessionHasErrors('phone');
        $this->put($url, ['phone' => '0918 123 4567'])->assertSessionHasErrors('phone');
        $this->assertSame('+639171234567', $admin->fresh()->phone);
        $this->assertNotNull($admin->fresh()->phone_verified_at);

        $this->put($url, ['phone' => '0917 123 4567'])->assertSessionHasNoErrors();
        $this->assertNotNull($admin->fresh()->phone_verified_at);

        $this->put($url, ['phone' => '+63 919-123-4567'])->assertSessionHasNoErrors();
        $this->assertSame('+639191234567', $admin->fresh()->phone);
        $this->assertNull($admin->fresh()->phone_verified_at);
    }

    public function test_uploaded_profile_photo_is_saved_and_served_through_a_signed_url(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);
        EmployeeProfile::create([
            'user_id' => $admin->id,
            'employee_id' => 'BSLCNPH-000001',
            'department' => 'Administration',
            'position' => 'Administrator',
        ]);

        Storage::fake('supabase');

        $response = $this->actingAs($admin)
            ->post(route('admin.profile.photo'), [
                'photo' => UploadedFile::fake()->image('profile.png'),
            ]);

        $response->assertRedirect(route('admin.profile'));

        $photoPath = $admin->fresh()->employeeProfile->photo_path;
        $this->assertNotEmpty($photoPath);
        Storage::disk('supabase')->assertExists($photoPath);
        $this->assertStringNotContainsString('http', $photoPath);

        $this->mock(SupabaseStorage::class)
            ->shouldReceive('temporaryUrl')
            ->once()
            ->andReturn('https://storage.example/profile.png');

        $this->actingAs($admin)
            ->get(route('admin.profile.photo.show'))
            ->assertRedirect('https://storage.example/profile.png');
    }
}
