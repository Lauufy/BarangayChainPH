<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\EmailVerificationOtp;
use App\Services\AccountReactivation;
use App\Services\TextbeeSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

class AccountReactivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_citizen_can_cancel_then_reactivate_with_email_and_is_signed_in_only_after_verification(): void
    {
        Notification::fake();
        $citizen = $this->deactivated(['phone' => '+639171112222', 'phone_verified_at' => now()]);

        $this->post(route('login.store'), ['identifier' => $citizen->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('password')->assertSessionMissing(AccountReactivation::SESSION);
        $this->start($citizen);
        $this->get(route('account.reactivation.show'))->assertOk()
            ->assertSee('Reactivate Account')->assertSee('Text message (SMS)')->assertDontSee($citizen->phone);
        Notification::assertNothingSent();

        $this->post(route('verification.cancel'))->assertRedirect(route('login'))->assertSessionMissing(AccountReactivation::SESSION);
        $this->assertGuest();
        $this->assertSame('inactive', $citizen->fresh()->status);

        $this->start($citizen);
        $this->post(route('account.reactivation.send'), ['channel' => 'email'])->assertRedirect(route('verification.otp.show'));
        $this->assertGuest();
        $this->get(route('verification.otp.show'))->assertOk()->assertSee('Enter your code');

        $code = null;
        Notification::assertSentOnDemand(EmailVerificationOtp::class, function ($notice, $channels, $notifiable) use ($citizen, &$code): bool {
            foreach ($notice->toMail($notifiable)->introLines as $line) {
                if (preg_match('/^\d{6}$/', $line)) {
                    $code = $line;
                }
            }

            return $notifiable->routes['mail'] === $citizen->email && $code !== null;
        });

        $this->post(route('verification.otp.verify'), ['otp' => $code])->assertRedirect(route('citizen.dashboard'))
            ->assertSessionMissing('otp')->assertSessionMissing(AccountReactivation::SESSION);
        $this->assertAuthenticatedAs($citizen);
        $this->assertSame('active', $citizen->fresh()->status);
        $this->assertNull($citizen->fresh()->deactivated_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'status_changed', 'user_id' => $citizen->id, 'subject_id' => (string) $citizen->id]);
    }

    public function test_sms_verification_works_but_a_new_channel_does_not_reset_the_attempt_limit(): void
    {
        Notification::fake();
        $citizen = $this->deactivated(['phone' => '+639171112222', 'phone_verified_at' => now()]);
        $code = null;
        $this->mock(TextbeeSms::class)->shouldReceive('send')->twice()->withArgs(function ($phone, $message) use ($citizen, &$code): bool {
            preg_match('/\b\d{6}\b/', $message, $matches);
            $code = $matches[0] ?? null;

            return $phone === $citizen->phone && $code !== null;
        });

        $this->start($citizen);
        $this->post(route('account.reactivation.send'), ['channel' => 'email'])->assertRedirect(route('verification.otp.show'));
        $wrongCode = Hash::check('111111', session('otp.hash')) ? '222222' : '111111';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('verification.otp.verify'), ['otp' => $wrongCode])->assertSessionHasErrors('otp');
        }

        $this->post(route('account.reactivation.send'), ['channel' => 'sms'])->assertRedirect(route('verification.otp.show'));
        $this->post(route('verification.otp.verify'), ['otp' => $code])->assertSessionHasErrors(['otp' => 'Too many attempts. Please request a new code later.']);
        $this->assertGuest();

        $this->travel(11)->minutes();
        $this->post(route('verification.otp.verify'), ['otp' => $code])->assertSessionHasErrors(['otp' => 'The verification code is invalid or expired.']);
        $this->post(route('verification.otp.resend'))->assertSessionHas('success');
        $this->post(route('verification.otp.verify'), ['otp' => $code])->assertRedirect(route('citizen.dashboard'));
        $this->assertAuthenticatedAs($citizen);
    }

    public function test_deadline_is_checked_at_login_and_again_when_the_code_is_submitted(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $citizen = $this->deactivated(['deactivated_at' => now('UTC')->subDays(30)->addMinute()]);
        $this->start($citizen);
        $this->post(route('account.reactivation.send'), ['channel' => 'email'])->assertRedirect(route('verification.otp.show'));

        $this->travel(1)->minute();
        $this->post(route('verification.otp.verify'), ['otp' => '123456'])->assertRedirect(route('login'))
            ->assertSessionHasErrors(['identifier' => AccountReactivation::EXPIRED_MESSAGE]);
        $this->post(route('login.store'), ['identifier' => $citizen->email, 'password' => 'password'])
            ->assertSessionHasErrors(['identifier' => AccountReactivation::EXPIRED_MESSAGE]);
        $this->assertGuest();
        $this->assertSame('inactive', $citizen->fresh()->status);
    }

    public function test_linked_google_citizen_with_no_verified_contact_is_referred_to_staff(): void
    {
        Notification::fake();
        $citizen = $this->deactivated(['email_verified_at' => null, 'google_id' => 'linked-citizen']);
        Socialite::fake('google', SocialiteUser::fake(['id' => $citizen->google_id, 'email' => $citizen->email, 'email_verified' => true]));

        $this->get(route('google.callback'))->assertRedirect(route('account.reactivation.show'));
        $this->get(route('account.reactivation.show'))->assertOk()->assertSee('Please contact barangay staff');
        $this->post(route('account.reactivation.send'), ['channel' => 'email'])->assertSessionHasErrors('channel');
        Notification::assertNothingSent();
        $this->assertGuest();
    }

    public function test_only_an_administrator_can_restore_a_self_deactivated_staff_account(): void
    {
        $staff = $this->deactivated(['role' => 'staff']);
        $this->post(route('login.store'), ['identifier' => $staff->email, 'password' => 'password'])
            ->assertSessionHasErrors(['identifier' => 'Your staff account is deactivated. Please contact an administrator to reactivate it.'])
            ->assertSessionMissing(AccountReactivation::SESSION);
        $this->assertGuest();

        $operator = User::factory()->create(['role' => 'staff', 'permissions' => ['users.view', 'users.change-status']]);
        $this->assertTrue($operator->hasPermission('users.change-status'));
        $this->actingAs($operator)->patch(route('admin.users.status', $staff), ['status' => 'active'])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->patch(route('admin.users.status', $staff), ['status' => 'suspended'])
            ->assertRedirect()
            ->assertSessionHas('error_warning.title', 'Access denied');
        $this->assertSame('inactive', $staff->fresh()->status);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.users.status', $staff), ['status' => 'active'])->assertRedirect(route('admin.users.index'));
        $this->assertSame('active', $staff->fresh()->status);
        $this->assertNull($staff->fresh()->deactivated_at);
    }

    public function test_reactivation_is_rejected_if_the_session_is_already_signed_in(): void
    {
        Notification::fake();
        $citizen = $this->deactivated();
        $this->start($citizen);
        $this->post(route('account.reactivation.send'), ['channel' => 'email'])->assertRedirect(route('verification.otp.show'));

        $other = User::factory()->create(['role' => 'citizen']);
        $this->actingAs($other)->post(route('verification.otp.verify'), ['otp' => '123456'])
            ->assertRedirect(route('login'))->assertSessionMissing('otp')->assertSessionMissing(AccountReactivation::SESSION);
        $this->assertAuthenticatedAs($other);
        $this->assertSame('inactive', $citizen->fresh()->status);
    }

    private function deactivated(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role' => 'citizen', 'status' => 'inactive', 'deactivated_at' => now('UTC')->subDay()]);
    }

    private function start(User $user): void
    {
        $this->post(route('login.store'), ['identifier' => $user->email, 'password' => 'password'])->assertRedirect(route('account.reactivation.show'));
    }
}
