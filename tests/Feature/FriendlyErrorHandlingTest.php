<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FriendlyErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_citizen_is_sent_back_from_admin_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'citizen']))
            ->from(route('home'))->get(route('admin.dashboard'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('error_warning.message', "You don't have permission to access this page or action.");
    }

    public function test_staff_without_permission_gets_dashboard_on_direct_access(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]))
            ->get(route('admin.permits.index'))->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('error_warning.title', 'Access denied');
    }

    public function test_guest_returns_to_intended_page_after_login(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::factory()->create([
            'role' => 'citizen', 'two_factor_enabled' => false, 'password' => 'StrongPass123!',
        ]);
        $url = route('citizen.dashboard', ['full' => 1]);
        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
        $this->get(route('login'))->assertOk()->assertSee('Please log in to continue.');
        $this->post(route('login.store'), [
            'identifier' => $user->email, 'password' => 'StrongPass123!',
        ])->assertRedirect(route('verification.otp.show'));
        $this->assertGuest();
        $this->withSession(['otp' => array_replace(session('otp'), [
            'hash' => \Illuminate\Support\Facades\Hash::make('123456'),
        ])])->post(route('verification.otp.verify'), ['otp' => '123456'])
            ->assertRedirect($url)->assertSessionMissing('url.intended');
    }

    public function test_unknown_url_flashes_a_warning_once(): void
    {
        $this->get('/unknown-test-page')->assertRedirect(route('home'))
            ->assertSessionHas('error_warning.code', 'Error 404: Not Found');
        $this->get('/')->assertOk()->assertDontSee('Technical details')
            ->assertSee('Error 404: Not Found')
            ->assertSee("The page or record you're looking for doesn't exist or was removed.");
        $this->get('/')->assertOk()->assertDontSee('Page not found');
    }

    public function test_missing_record_redirects_back(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.permits.index'))->get(route('admin.permits.show', 999999))
            ->assertRedirect(route('admin.permits.index'))->assertSessionHas('error_warning.title', 'Page not found');
    }

    public function test_external_and_same_page_referrers_fall_back_to_dashboard(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'citizen']));
        foreach (['https://example.org/', url('/missing').'?again=1'] as $previous) {
            $this->from($previous)->get('/missing')->assertRedirect(route('citizen.dashboard'));
        }
    }

    public function test_failed_redirect_does_not_bounce_between_missing_pages(): void
    {
        $this->from(url('/missing-b'))->get('/missing-a')->assertRedirect('/missing-b');
        $this->from(url('/missing-a'))->get('/missing-b')->assertRedirect(route('home'));
    }

    public function test_blocked_ajax_request_returns_only_safe_json(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff', 'permissions' => []]))
            ->get(route('admin.permits.index'), ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'])
            ->assertForbidden()->assertHeader('X-Error-Modal', '1')
            ->assertHeader('X-Error-Code', 'Error 403: Forbidden (InsufficientScope)')
            ->assertExactJson([
                'title' => 'Access denied', 'message' => "You don't have permission to access this page or action.",
            ]);
    }

    public function test_web_failures_flash_only_public_messages(): void
    {
        foreach ([
            419 => 'Your session expired. Please try again.',
            429 => 'Too many attempts. Please wait a moment.',
            500 => 'Something went wrong on our side. Please try again.',
        ] as $status => $message) {
            Route::middleware('web')->get('/web-error-'.$status, fn () => abort($status, 'private details'));
            $this->from(route('home'))->get('/web-error-'.$status)
                ->assertRedirect(route('home'))->assertSessionHas('error_warning.message', $message);
        }
    }

    public function test_validation_keeps_its_field_errors(): void
    {
        $this->postJson(route('login.store'), [])->assertUnprocessable()
            ->assertJsonValidationErrors(['identifier', 'password'])->assertHeaderMissing('X-Error-Modal');
    }

    public function test_json_errors_keep_status_without_exposing_details(): void
    {
        $this->getJson(route('admin.dashboard'))->assertUnauthorized()->assertJsonPath('message', 'Please log in to continue.');
        $this->getJson('/missing')->assertNotFound()->assertJsonStructure(['title', 'message']);
        foreach ([419, 429, 500] as $status) {
            Route::get('/error-'.$status, fn () => $status === 500
                ? throw new \RuntimeException('private details') : abort($status, 'private details'));
            $this->getJson('/error-'.$status)->assertStatus($status)
                ->assertJsonStructure(['title', 'message'])->assertDontSee('private details');
        }
    }
}
