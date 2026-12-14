<?php

namespace Tests\Feature;

use App\Models\ServiceFee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceFeeManagementTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/payments/fees';

    public function test_only_admin_can_manage_fees_even_with_payment_permissions(): void
    {
        foreach (['citizen', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role, 'permissions' => [
                'payments.view', 'payments.confirm-cash', 'payments.waive', 'payments.refund',
            ]]);
            $this->actingAs($user)->get(self::URL)->assertRedirect()->assertSessionHas('error_warning.title', 'Access denied');
            $this->getJson(self::URL)->assertForbidden();
            $this->putJson(self::URL.'/barangay-clearance', ['barangay-clearance' => '0', 'revision' => 0])->assertForbidden();
        }
        $this->assertDatabaseCount('service_fees', 0);
    }

    public function test_admin_can_save_audited_fees_and_stale_edits_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(self::URL)->assertOk()->assertSee('Not configured')->assertSee('inputmode="decimal"', false);
        $url = self::URL.'/barangay-clearance';
        $this->put($url, ['barangay-clearance' => '125.50', 'revision' => 0, 'updated_by' => 999])
            ->assertRedirect(self::URL)->assertSessionHas('success');
        $this->get(self::URL)->assertOk()->assertSee('125.50');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'service_fee.saved', 'ip_address' => '127.0.0.1']);
        $this->put($url, ['barangay-clearance' => '125.5', 'revision' => 1])->assertSessionHas('info');
        $this->put($url, ['barangay-clearance' => '0', 'revision' => 1])->assertSessionHas('success');
        $this->put($url, ['barangay-clearance' => '50', 'revision' => 1])->assertSessionHasErrors('barangay-clearance');
        $fee = ServiceFee::sole();
        $this->assertSame('0.00', $fee->amount);
        $this->assertSame(2, $fee->revision);
        $this->assertSame($admin->id, $fee->updated_by);
    }

    public function test_invalid_fees_and_unknown_services_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach (['-1', '1.001', '1e2', '', '10000000000', 'abc'] as $value) {
            $this->put(self::URL.'/barangay-clearance', ['barangay-clearance' => $value, 'revision' => 0])
                ->assertSessionHasErrors('barangay-clearance');
        }
        $this->putJson(self::URL.'/unknown')->assertNotFound();
        $this->assertDatabaseCount('service_fees', 0);
    }

    public function test_actions_require_payment_view_and_are_not_defaults(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['payments.waive']]);
        $this->assertFalse($staff->hasPermission('payments.waive'));
        $staff->permissions = ['payments.view', 'payments.waive'];
        $this->assertTrue($staff->hasPermission('payments.waive'));
        $this->assertFalse($staff->hasPermission('payments.refund'));
        $this->assertNotContains('payments.view', config('permissions.staff_defaults'));
    }
}
