<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_admin_dashboard_keeps_notifications_unread_without_individual_read_action(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $notification = $admin->notifications()->create([
            'id' => 'a4d1ba9c-1a0b-4d44-a87b-100001234572',
            'type' => 'App\\Notifications\\ServiceRequestApproved',
            'data' => [
                'title' => 'Application approved',
                'message' => 'Your application has been approved.',
                'url' => route('admin.dashboard'),
            ],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.notifications.sections.list'));

        $response->assertOk()
            ->assertSee('Application approved')
            ->assertSee('action="'.route('admin.notifications.read', $notification->id).'"', false)
            ->assertDontSee('Mark as read');
        $this->assertNull($notification->fresh()->read_at);

        $this->post(route('admin.notifications.read', $notification->id), ['open' => 1])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_notifications_full_page_fallback_renders_the_selected_filter_and_pagination(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (range(1, 11) as $number) {
            $admin->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\ServiceRequestApproved',
                'data' => ['title' => 'Notification '.$number, 'message' => 'Fallback message.'],
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['full' => 1, 'filter' => 'unread']))
            ->assertOk()
            ->assertSee('Notification')
            ->assertSee('Unread')
            ->assertSee('full=1')
            ->assertSee('page=2')
            ->assertDontSee('data-lazy-section', false);

        $this->get(route('admin.notifications.index', ['full' => 1, 'filter' => 'unread', 'page' => 2]))
            ->assertOk()
            ->assertDontSee('data-lazy-section', false);
    }

    public function test_explicit_admin_mark_as_read_action_only_reads_the_selected_notification(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $notification = $admin->notifications()->create([
            'id' => 'a4d1ba9c-1a0b-4d44-a87b-100001234573',
            'type' => 'App\\Notifications\\ServiceRequestApproved',
            'data' => [],
        ]);
        $otherNotification = $admin->notifications()->create([
            'id' => 'a4d1ba9c-1a0b-4d44-a87b-100001234574',
            'type' => 'App\\Notifications\\IdentityVerificationReviewed',
            'data' => [],
        ]);

        $response = $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.notifications.read', $notification->id));

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertNull($otherNotification->fresh()->read_at);
    }
}
