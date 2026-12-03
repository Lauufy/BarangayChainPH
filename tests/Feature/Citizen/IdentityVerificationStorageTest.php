<?php

namespace Tests\Feature\Citizen;

use App\Models\IdentityVerification;
use App\Models\User;
use App\Services\DataErasureService;
use App\Services\SupabaseStorage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class IdentityVerificationStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_schema_keeps_only_the_back_storage_key(): void
    {
        $this->assertTrue(Schema::hasColumn('identity_verifications', 'document_back_key'));
        $this->assertFalse(Schema::hasColumn('identity_verifications', 'document_original_name'));
        $this->assertFalse(Schema::hasColumn('identity_verifications', 'document_back_path'));
        $this->assertFalse(Schema::hasColumn('identity_verifications', 'document_back_original_name'));
        $this->assertFalse(Schema::hasColumn('identity_verifications', 'document_validation_requires_review'));
    }

    public function test_erasing_a_citizen_removes_all_identity_files_from_private_storage(): void
    {
        Storage::fake('supabase');
        $user = User::factory()->create(['role' => 'citizen']);
        $profile = $user->citizenProfile()->create([
            'full_name' => $user->name,
            'date_of_birth' => '1990-01-01',
            'barangay' => 'San Luis',
            'address' => 'Private address',
        ]);
        $paths = [
            "identity-documents/{$user->id}/front.jpg",
            "identity-documents/{$user->id}/back.jpg",
            "identity-selfies/{$user->id}/selfie.jpg",
            "identity-documents/{$user->id}/superseded-front.jpg",
        ];
        foreach ($paths as $path) {
            Storage::disk('supabase')->put($path, 'private image');
        }

        $verification = $user->identityVerifications()->create([
            'status' => IdentityVerification::VERIFIED,
            'document_type' => 'Philippine National ID',
            'document_path' => $paths[0],
            'document_back_key' => $paths[1],
            'selfie_path' => $paths[2],
        ]);
        $verification->forceFill(['revision_history' => [[
            'reason' => 'The front image was unclear.',
            'items' => ['document_path'],
            'previous_files' => ['document_path' => $paths[3]],
        ]]])->save();

        $result = app(DataErasureService::class)->erase($user);

        $this->assertSame(4, $result['files']);
        foreach ($paths as $path) {
            Storage::disk('supabase')->assertMissing($path);
        }
        $this->assertDatabaseMissing('identity_verifications', ['user_id' => $user->id]);
        $this->assertDatabaseHas('citizen_profiles', [
            'id' => $profile->id,
            'user_id' => null,
            'full_name' => null,
            'date_of_birth' => null,
        ]);
    }

    public function test_failed_identity_file_deletion_keeps_paths_for_a_later_erasure_retry(): void
    {
        Storage::fake('supabase');
        $user = User::factory()->create(['role' => 'citizen']);
        $path = "identity-documents/{$user->id}/front.jpg";
        Storage::disk('supabase')->put($path, 'private image');
        $user->identityVerifications()->create([
            'status' => IdentityVerification::PENDING,
            'document_type' => 'Philippine National ID',
            'document_path' => $path,
        ]);
        $storage = $this->mock(SupabaseStorage::class);
        $storage->shouldReceive('delete')->once()->with($path)->andReturn(false);
        $storage->shouldReceive('delete')->once()->with($path)
            ->andReturnUsing(fn (string $file): bool => Storage::disk('supabase')->delete($file));
        $erasure = app(DataErasureService::class);

        try {
            $erasure->erase($user);
            $this->fail('A failed identity file deletion must stop erasure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Identity evidence could not be deleted. The erasure can be retried.', $exception->getMessage());
        }

        $this->assertNull($user->fresh()->erased_at);
        $this->assertDatabaseHas('identity_verifications', ['user_id' => $user->id, 'document_path' => $path]);
        Storage::disk('supabase')->assertExists($path);

        $result = $erasure->erase($user);

        $this->assertSame(1, $result['files']);
        $this->assertDatabaseMissing('identity_verifications', ['user_id' => $user->id]);
        Storage::disk('supabase')->assertMissing($path);
    }

    public function test_retention_retries_failed_deletion_of_historical_identity_evidence(): void
    {
        config(['filesystems.disks.identity-retention' => ['driver' => 'local']]);
        $storage = Storage::fake('identity-retention');
        Storage::set('supabase', $storage);

        $user = User::factory()->create(['role' => 'citizen']);
        $path = "identity-documents/{$user->id}/superseded-front.jpg";
        $storage->put($path, 'historical private evidence');
        $verification = $user->identityVerifications()->create([
            'status' => IdentityVerification::VERIFIED,
            'document_type' => 'Philippine National ID',
            'reviewed_at' => now()->subDays(config('privacy.retention.identity_files_after_verification_days') + 1),
        ]);
        $verification->forceFill(['revision_history' => [[
            'reason' => 'The front image was unclear.',
            'items' => ['document_path'],
            'previous_files' => ['document_path' => $path],
        ]]])->save();
        $disk = $this->mock(SupabaseStorage::class);
        $disk->shouldReceive('delete')->once()->with($path)->andReturn(false);
        $disk->shouldReceive('delete')->once()->with($path)
            ->andReturnUsing(fn (string $file): bool => $storage->delete($file));

        $this->assertSame(1, Artisan::call('privacy:enforce-retention', ['--force' => true]));
        $this->assertSame($path, $verification->fresh()->revision_history[0]['previous_files']['document_path']);
        $storage->assertExists($path);

        $this->assertSame(0, Artisan::call('privacy:enforce-retention', ['--force' => true]));
        $this->assertSame([], $verification->fresh()->revision_history[0]['previous_files']);
        $storage->assertMissing($path);
    }

    public function test_revision_migration_preserves_existing_identity_rows(): void
    {
        config(['database.connections.permission_migration_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge('permission_migration_test');
        $defaultConnection = DB::getDefaultConnection();

        try {
            DB::setDefaultConnection('permission_migration_test');
            Schema::create('service_requests', function (Blueprint $table): void {
                $table->id();
            });
            Schema::create('identity_verifications', function (Blueprint $table): void {
                $table->id();
                $table->string('status', 16)->default('pending');
            });
            DB::table('identity_verifications')->insert([
                'id' => 17,
                'status' => IdentityVerification::VERIFIED,
            ]);

            $migration = require database_path('migrations/2026_11_29_180000_add_identity_revision_history.php');
            $migration->up();

            $this->assertSame(IdentityVerification::VERIFIED, DB::table('identity_verifications')->where('id', 17)->value('status'));
            $this->assertTrue(Schema::hasColumn('identity_verifications', 'revision_history'));
            $this->assertNull(DB::table('identity_verifications')->where('id', 17)->value('revision_history'));
        } finally {
            DB::setDefaultConnection($defaultConnection);
            DB::purge('permission_migration_test');
        }
    }
}
