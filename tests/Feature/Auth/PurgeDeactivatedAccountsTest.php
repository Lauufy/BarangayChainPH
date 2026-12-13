<?php

namespace Tests\Feature\Auth;

use App\Models\BlockchainRecord;
use App\Models\IdentityVerification;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SupabaseStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurgeDeactivatedAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_only_deletes_self_deactivated_citizens_and_staff_at_or_after_the_cutoff(): void
    {
        $this->freezeSecond();
        $cutoff = now('UTC')->subDays(30);
        $citizen = User::factory()->create(['role' => 'citizen', 'status' => 'inactive', 'deactivated_at' => $cutoff]);
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'inactive', 'deactivated_at' => $cutoff->copy()->subSecond()]);
        $employee = $staff->employeeProfile()->create(['employee_id' => 'STAFF-42', 'department' => 'Operations', 'position' => 'Clerk']);
        $recent = User::factory()->create(['role' => 'citizen', 'status' => 'inactive', 'deactivated_at' => $cutoff->copy()->addSecond()]);
        $administrativelyInactive = User::factory()->create(['role' => 'citizen', 'status' => 'inactive']);
        $reactivated = User::factory()->create(['role' => 'staff', 'status' => 'active', 'deactivated_at' => $cutoff]);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'inactive', 'deactivated_at' => $cutoff]);

        $this->artisan('accounts:purge-deactivated')->expectsOutput('Accounts eligible for deletion: 2')->assertSuccessful();
        $this->assertModelExists($citizen);
        $this->assertModelExists($staff);

        $this->artisan('accounts:purge-deactivated --force')->expectsOutput('Accounts deleted: 2. Accounts that could not be deleted: 0.')->assertSuccessful();
        $this->assertModelMissing($citizen);
        $this->assertModelMissing($staff);
        $this->assertNull($employee->fresh()->user_id);
        $this->assertSame('STAFF-42', $employee->fresh()->employee_id);
        foreach ([$recent, $administrativelyInactive, $reactivated, $admin] as $account) {
            $this->assertModelExists($account);
        }
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'users.deleted', 'actor_type' => 'system', 'outcome' => 'success', 'subject_id' => (string) $staff->id,
        ]);

        $this->artisan('accounts:purge-deactivated --force')->expectsOutput('Accounts deleted: 0. Accounts that could not be deleted: 0.')->assertSuccessful();
    }

    public function test_purge_keeps_issued_permits_and_ticket_history_after_the_account_is_deleted(): void
    {
        Storage::fake('supabase');
        $user = User::factory()->create(['role' => 'citizen', 'status' => 'inactive', 'deactivated_at' => now('UTC')->subDays(31)]);
        $profile = $user->citizenProfile()->create(['full_name' => $user->name]);
        $photo = 'identity-selfies/in-person/test.jpg';
        Storage::disk('supabase')->put($photo, 'private test image');
        $inPerson = $profile->identityVerifications()->create([
            'user_id' => $user->id, 'verification_method' => IdentityVerification::IN_PERSON,
            'status' => IdentityVerification::VERIFIED, 'selfie_path' => $photo, 'consented_at' => now(), 'reviewed_at' => now(),
        ]);
        $request = ServiceRequest::factory()->create(['user_id' => $user->id, 'status' => ServiceRequest::APPROVED]);
        $permit = $request->issuedDocuments()->create([
            'document_uuid' => (string) str()->uuid(), 'document_number' => 'PERMIT-42', 'version' => 1,
            'disk' => 'supabase', 'file_path' => 'issued-documents/42.pdf', 'file_hash' => hash('sha256', 'fake PDF'), 'issued_at' => now(),
        ]);
        $chain = BlockchainRecord::create([
            'issued_document_id' => $permit->id, 'network' => 'sepolia', 'tx_hash' => '0x'.str_repeat('a', 64),
        ]);
        $ticket = $request->ticket()->create(['user_id' => $user->id]);
        $message = $ticket->messages()->create(['user_id' => $user->id, 'body' => 'Please check my permit.']);
        Password::broker()->createToken($user);
        DB::table('sessions')->insert(['id' => 'test-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->artisan('accounts:purge-deactivated --force')->assertSuccessful();
        $this->assertModelMissing($user);
        $this->assertNull($profile->fresh()->user_id);
        $this->assertNull($inPerson->fresh()->user_id);
        $this->assertSame($profile->id, $inPerson->fresh()->citizen_profile_id);
        Storage::disk('supabase')->assertExists($photo);
        $this->assertSame($profile->id, $request->fresh()->citizen_profile_id);
        $this->assertNull($request->fresh()->user_id);
        $this->assertSame('PERMIT-42', $permit->fresh()->document_number);
        $this->assertSame($chain->tx_hash, $chain->fresh()->tx_hash);
        $this->assertNull($ticket->fresh()->user_id);
        $this->assertSame(Ticket::CLOSED, $ticket->fresh()->status);
        $this->assertNull($message->fresh()->user_id);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseMissing('sessions', ['id' => 'test-session']);

        $this->from(route('login'))->followingRedirects()->post(route('login.store'), [
            'identifier' => $user->email, 'password' => 'password',
        ])->assertOk()->assertSee('Invalid credentials.')->assertSee('Need help signing in? Please contact barangay staff.');
        $this->assertGuest();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.tickets.show', $ticket))
            ->assertOk()->assertSee('Please check my permit.')->assertSee('Former account');
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'Testing a closed ticket.'])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
    }

    public function test_failed_identity_cleanup_preserves_account_links_and_can_be_retried(): void
    {
        Storage::fake('supabase');
        $user = User::factory()->create(['role' => 'citizen', 'status' => 'inactive', 'deactivated_at' => now('UTC')->subDays(31)]);
        $request = ServiceRequest::factory()->create(['user_id' => $user->id]);
        $path = 'identity-documents/test/front.jpg';
        Storage::disk('supabase')->put($path, 'private test image');
        $verification = $user->identityVerifications()->create([
            'document_type' => 'Philippine National ID', 'status' => IdentityVerification::PENDING, 'document_path' => $path,
        ]);
        $storage = $this->mock(SupabaseStorage::class);
        $storage->shouldReceive('delete')->once()->with($path)->andReturn(false);
        $storage->shouldReceive('delete')->once()->with($path)
            ->andReturnUsing(fn (string $file): bool => Storage::disk('supabase')->delete($file));

        $this->artisan('accounts:purge-deactivated --force')->expectsOutput('Accounts deleted: 0. Accounts that could not be deleted: 1.')->assertFailed();
        $this->assertModelExists($user);
        $this->assertModelExists($verification);
        $this->assertSame($user->id, $request->fresh()->user_id);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'account_deactivation.purge_failed', 'actor_type' => 'system', 'outcome' => 'failed',
            'subject_id' => (string) $user->id,
        ]);

        $this->artisan('accounts:purge-deactivated --force')->assertSuccessful();
        $this->assertModelMissing($user);
        $this->assertModelMissing($verification);
        $this->assertNull($request->fresh()->user_id);
        Storage::disk('supabase')->assertMissing($path);
    }
}
