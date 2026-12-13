<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AccountDeactivationTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['citizen', 'citizen.profile'])]
    #[TestWith(['staff', 'admin.profile'])]
    public function test_profile_deactivation_records_the_account_and_signs_out(string $role, string $profileRoute): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['role' => $role]);
        $otherUser = User::factory()->create(['role' => 'citizen']);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($user)->get(route($profileRoute))
            ->assertOk()
            ->assertSeeInOrder(['Change Password', 'Two-Factor Authentication', 'Deactivate Account'])
            ->assertSee('id="profile-deactivation-modal"', false);

        $this->post(route('profile.deactivate'), ['user_id' => $otherUser->id])
            ->assertRedirect(route('home'))
            ->assertSessionHas('success', 'Your account has been deactivated.');

        $this->assertGuest();
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $user->refresh();
        $this->assertSame('inactive', $user->status);
        $this->assertSame(now('UTC')->toIso8601String(), $user->deactivated_at->toIso8601String());
        $this->assertSame('active', $otherUser->refresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'status_changed',
            'outcome' => 'success',
            'user_id' => $user->id,
            'subject_id' => (string) $user->id,
        ]);

        $this->travel(1)->minute();
        $this->actingAs($user)->post(route('profile.deactivate'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue($user->deactivated_at->equalTo($user->fresh()->deactivated_at));
    }

    public function test_guests_and_administrators_cannot_deactivate(): void
    {
        $this->post(route('profile.deactivate'))->assertRedirect(route('login'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.profile'))->assertOk()->assertDontSee('Deactivate Account');
        $this->post(route('profile.deactivate'))
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');

        $this->assertSame('active', $admin->refresh()->status);
        $this->assertNull($admin->deactivated_at);
    }

    public function test_an_admin_status_change_clears_the_previous_deactivation_timestamp(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['role' => 'citizen', 'status' => 'inactive', 'deactivated_at' => now('UTC')]);

        $this->actingAs($admin)->patch(route('admin.users.status', $user), ['status' => 'inactive'])->assertRedirect();
        $this->assertNotNull($user->refresh()->deactivated_at);

        $this->patch(route('admin.users.status', $user), ['status' => 'active'])->assertRedirect();
        $this->assertSame('active', $user->refresh()->status);
        $this->assertNull($user->deactivated_at);
    }
}
