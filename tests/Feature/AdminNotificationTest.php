<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BlockchainHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_alerts_follow_permissions_and_only_transition_on_known_signals(): void
    {
        $this->freezeSecond();
        config(['blockchain.heartbeat_minutes' => 5]);
        $health = app(BlockchainHealthService::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['contracts.view']]);
        $others = [
            User::factory()->create(['role' => 'staff', 'permissions' => []]),
            User::factory()->create(['role' => 'admin', 'status' => 'inactive']),
            User::factory()->create(['role' => 'citizen']),
        ];
        $health->heartbeat('worker');
        $this->travel(6)->minutes();
        $health->checkProcessing();
        $notice = $staff->notifications()->sole();
        $this->assertSame('worker', $notice->data['condition']);
        foreach ($others as $other) {
            $this->assertFalse($other->notifications()->exists());
        }
        $admin->notifications()->sole()->markAsRead();
        $health->checkProcessing();
        $this->assertNotNull($admin->notifications()->sole()->read_at);
        $staff->forceFill(['permissions' => []])->save();
        $this->actingAs($staff)->get(route('admin.notifications.sections.list'))
            ->assertOk()->assertDontSee('Blockchain alert')->assertViewHas('unreadCount', 0);
        $this->postJson(route('admin.notifications.read', $notice->id))->assertNotFound();
        $this->postJson(route('admin.notifications.read-all'))->assertOk();
        $this->assertNull($notice->fresh()->read_at);
        $this->travel(8)->days();
        $health->checkProcessing();
        $this->assertSame(1, $admin->notifications()->count());
        $health->heartbeat('worker');
        $health->checkProcessing();
        $health->checkProcessing();
        $this->assertFalse($admin->unreadNotifications()->sole()->data['open']);
        $this->assertSame(1, $staff->notifications()->count());
    }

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
