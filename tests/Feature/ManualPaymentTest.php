<?php

namespace Tests\Feature;

use App\Models\Discount;
use App\Models\Payment;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentIssuer;
use Database\Seeders\BarangayFeeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $citizen;

    private User $admin;

    private ServiceRequest $application;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('supabase');
        $this->citizen = User::factory()->create(['role' => 'citizen']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->application = ServiceRequest::create([
            'user_id' => $this->citizen->id, 'reference_number' => 'BRGY-20261215-0001',
            'service_type' => ServiceRequest::BARANGAY_CLEARANCE, 'applicant_name' => 'Test Resident',
            'address' => 'San Luis', 'age' => 30, 'purpose' => 'Employment', 'status' => ServiceRequest::PROCESSING,
        ]);
    }

    public function test_payment_tables_expose_validated_filters_and_keep_the_active_tab(): void
    {
        $this->actingAs($this->admin);
        foreach (['verification', 'receipts', 'methods', 'fees', 'discounts'] as $tab) {
            $route = in_array($tab, ['verification', 'receipts']) ? 'admin.payments.index' : 'admin.payments.settings';
            $this->get(route($route, ['tab' => $tab, 'sort' => 'oldest', 'search' => 'missing']))
                ->assertOk()->assertSee('name="search"', false)->assertSee('Sort by date')
                ->assertSee('Filters')->assertSee('name="tab" value="'.$tab.'"', false);
        }
        $this->getJson(route('admin.payments.settings', ['filter' => 'invalid', 'sort' => 'bad']))
            ->assertUnprocessable()->assertJsonValidationErrors(['filter', 'sort']);
        $this->seed(BarangayFeeSeeder::class);
        $this->get(route('admin.payments.settings', ['tab' => 'fees', 'filter' => 'paid']))
            ->assertOk()->assertSee('fee-'.ServiceRequest::BARANGAY_CLEARANCE)
            ->assertDontSee('fee-'.ServiceRequest::CERTIFICATE_OF_INDIGENCY);
    }

    public function test_payment_cards_use_confirmation_time_and_ignore_table_filters(): void
    {
        $this->freezeTime();
        $this->actingAs($this->admin);
        $this->get(route('admin.payments.index'))->assertOk()->assertSee('₱0.00');
        $start = now('Asia/Manila')->startOfDay()->utc();
        foreach ([
            ['paid', 1255, $start->copy()->subSecond()],
            ['paid', 3025, $start],
            ['rejected', 6000, $start],
            ['for_verification', 8000, null],
        ] as $i => [$status, $amount, $reviewed]) {
            $application = $this->application->replicate();
            $application->reference_number = 'CARD-'.$i;
            $application->save();
            Payment::create([
                'service_request_id' => $application->id, 'submitted_by' => $this->citizen->id,
                'status' => $status, 'method' => $i === 0 ? 'cash' : 'qr', 'amount' => $amount,
                'reviewed_at' => $reviewed,
            ]);
        }
        foreach (['verification', 'receipts', 'methods', 'fees', 'discounts'] as $tab) {
            $route = in_array($tab, ['verification', 'receipts']) ? 'admin.payments.index' : 'admin.payments.settings';
            $this->get(route($route, ['tab' => $tab, 'search' => 'no results']))
                ->assertOk()->assertViewHas('stats', fn ($stats) => $stats->pending === 1 && $stats->received === 2)
                ->assertSeeInOrder(['Awaiting Verification', 'Payments Received', 'Collected Today', '₱30.25',
                    'Total Collections', '₱42.80', 'aria-label="Payments &amp; Fees"'], false);
        }
    }

    public function test_verification_filters_use_manila_dates_and_preserve_pagination(): void
    {
        $this->actingAs($this->admin);
        $midnight = now('Asia/Manila')->startOfDay();
        foreach (range(0, 11) as $i) {
            $application = $this->application->replicate();
            $application->reference_number = 'PAGE-'.$i;
            $application->save();
            Payment::create([
                'service_request_id' => $application->id, 'submitted_by' => $this->citizen->id,
                'status' => 'for_verification', 'method' => 'qr', 'reference' => 'TEST-'.$i,
                'amount' => 5000, 'proof_path' => 'test.png',
                'created_at' => $midnight->copy()->addMinutes($i - 1)->timezone(config('app.timezone')),
            ]);
        }
        $params = ['from' => $midnight->toDateString(), 'to' => $midnight->toDateString(),
            'filter' => 'small', 'search' => 'PAGE-', 'sort' => 'oldest'];
        $this->get(route('admin.payments.index', $params))->assertOk()
            ->assertViewHas('payments', fn ($rows) => $rows->total() === 11
                && $rows->first()->reference === 'TEST-1' && str_contains($rows->nextPageUrl(), 'filter=small'));
        $this->get(route('admin.payments.index', $params + ['page' => 2]))->assertOk()
            ->assertViewHas('payments', fn ($rows) => $rows->first()->reference === 'TEST-11');
    }

    public function test_fee_schedule_is_repeatable_and_preserves_other_fees(): void
    {
        ServiceFee::create(['service_type' => ServiceRequest::BUSINESS_CLEARANCE, 'amount' => 1234]);
        $this->seed(BarangayFeeSeeder::class);
        $this->seed(BarangayFeeSeeder::class);
        foreach ([ServiceRequest::BARANGAY_CLEARANCE => 6000,
            ServiceRequest::CERTIFICATE_OF_RESIDENCY => 6000, ServiceRequest::CERTIFICATE_OF_INDIGENCY => 0,
            ServiceRequest::COMMUNITY_TAX_CERTIFICATE => 1000, ServiceRequest::BUSINESS_CLEARANCE => 1234] as $type => $amount) {
            $this->assertDatabaseHas('service_fees', ['service_type' => $type, 'amount' => $amount]);
        }
        $this->assertDatabaseCount('discounts', 1);
        $this->assertDatabaseCount('service_fees', 5);
        $this->actingAs($this->admin);
        foreach (['barangay_id' => 6000, 'filing' => 5000] as $type => $amount) {
            ServiceFee::create(['service_type' => $type, 'amount' => $amount]);
            $this->post(route('admin.payments.fee'), ['service_type' => $type, 'fee' => '1'])
                ->assertSessionHasErrors('service_type');
            $this->assertDatabaseHas('service_fees', ['service_type' => $type, 'amount' => $amount]);
        }
        $this->get(route('admin.payments.settings', ['tab' => 'fees']))->assertOk()
            ->assertDontSee('Filing fee')->assertDontSee('Barangay ID')->assertDontSee('Fee listing only')
            ->assertSee('Barangay Clearance')->assertSee('Certificate of Residency')->assertSee('Free');
        $this->get(route('admin.payments.settings', ['tab' => 'discounts']))->assertOk()->assertSee('Pay ₱5.00');
        $this->post(route('admin.payments.discount'), ['name' => 'Bad rate', 'kind' => 'rate', 'value' => 5])->assertSessionHasErrors('service_type');
    }

    public function test_approval_applies_special_price_atomically_only_to_cedula(): void
    {
        $this->seed(BarangayFeeSeeder::class);
        $discount = Discount::firstOrFail();
        $a = $this->application;
        $this->actingAs($this->admin);
        $url = route('admin.permits.approve', $a);
        $data = ['expires_at' => now()->addYear()->toDateString(), 'discount_id' => $discount->id];
        $this->post($url, $data + ['expected_fee' => 6000])->assertSessionHasErrors('discount_id');
        $this->assertSame(ServiceRequest::PROCESSING, $a->refresh()->status);
        $this->assertDatabaseCount('issued_documents', 0);
        $a->update(['service_type' => ServiceRequest::COMMUNITY_TAX_CERTIFICATE, 'processed_by' => $this->admin->id, 'age' => 70,
            'details' => ['nationality' => 'Filipino', 'occupation' => 'Retired', 'annual_income' => '10000']]);
        $other = Discount::create(['name'=>'Other','kind'=>'fixed','value'=>100]);
        $this->post($url, array_replace($data,['discount_id'=>$other->id]))->assertSessionHasErrors('discount_id');
        unset($data['discount_id']);
        $this->get(route('admin.permits.show', $a))->assertOk()->assertSee('Pay ₱5.00')->assertSee('Senior Citizen · Automatic');
        $this->post($url, $data + ['expected_fee' => 2000])->assertSessionHasErrors('expected_fee');
        $this->post($url, $data + ['expected_fee' => 1000])->assertSessionHas('success');
        $a->refresh();
        $this->assertSame(1000, $a->original_fee);
        $this->assertSame(500, $a->discount_amount);
        $this->assertSame(500, $a->total_due);
        $this->assertSame('unpaid', $a->payment_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'discount_applied', 'user_id' => $this->admin->id]);
        $discount->update(['name' => 'Updated', 'value' => 400]);
        $this->assertSame('Senior Citizen — Cedula', $a->refresh()->discount_name);
        $this->assertSame(500, $a->total_due);
    }

    public function test_cedula_uses_profile_birthday_in_manila_even_when_recorded_age_differs(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 16:01:00', 'UTC'));
        $this->seed(BarangayFeeSeeder::class);
        $profile = $this->citizen->citizenProfile()->create(['full_name'=>'Test Resident','date_of_birth'=>'1966-12-15','barangay'=>'San Luis']);
        $a = $this->application;
        $a->update(['service_type'=>ServiceRequest::COMMUNITY_TAX_CERTIFICATE,'citizen_profile_id'=>$profile->id,
            'age'=>59,'details'=>['occupation'=>'Teacher','annual_income'=>'10000']]);
        $staff = User::factory()->create(['role'=>'staff','permissions'=>['permits.review','permits.approve']]);
        $a->update(['processed_by'=>$staff->id]);
        $this->actingAs($staff)->post(route('admin.permits.approve',$a),['expires_at'=>'2027-12-15'])->assertSessionHas('success');
        $this->assertSame(500,$a->refresh()->total_due);
        $this->assertDatabaseHas('audit_logs',['action'=>'discount_applied','user_id'=>$staff->id]);
    }

    public function test_underage_cedula_cannot_receive_the_automatic_discount_manually(): void
    {
        $this->travelTo('2026-12-15 12:00:00');
        $this->seed(BarangayFeeSeeder::class);
        $profile = $this->citizen->citizenProfile()->create(['full_name'=>'Test Resident','date_of_birth'=>'1966-12-16','barangay'=>'San Luis']);
        $a = $this->application;
        $a->update(['service_type'=>ServiceRequest::COMMUNITY_TAX_CERTIFICATE,'citizen_profile_id'=>$profile->id,
            'age'=>70,'details'=>['occupation'=>'Teacher','annual_income'=>'10000']]);
        $discount=Discount::sole();
        $this->actingAs($this->admin);
        $this->assertSame([], Discount::choices($a->service_type,1000));
        $this->get(route('admin.permits.show',$a))->assertOk()->assertDontSee('Senior Citizen · Automatic');
        $data=['expires_at'=>'2027-12-15'];
        $this->post(route('admin.permits.approve',$a),$data+['discount_id'=>$discount->id])->assertSessionHasErrors('discount_id');
        $this->post(route('admin.permits.approve',$a),$data)->assertSessionHas('success');
        $this->post(route('admin.payments.apply',$a),['discount_id'=>$discount->id,'amount'=>1000])->assertSessionHasErrors('discount_id');
        $this->assertSame(1000,$a->refresh()->total_due);
        $this->assertNull($a->discount_id);
    }

    public function test_final_price_is_not_a_deduction_and_never_increases_a_fee(): void
    {
        $this->seed(BarangayFeeSeeder::class);
        $discount = Discount::firstOrFail();
        $this->assertSame(500, $discount->total(ServiceRequest::COMMUNITY_TAX_CERTIFICATE, 2000));
        $this->assertFalse($discount->appliesTo(ServiceRequest::COMMUNITY_TAX_CERTIFICATE, 300));
        $this->assertFalse($discount->appliesTo(ServiceRequest::BARANGAY_CLEARANCE, 6000));
        $this->assertFalse($discount->appliesTo(ServiceRequest::CERTIFICATE_OF_INDIGENCY, 0));
    }

    private function image()
    {
        return UploadedFile::fake()->createWithContent('proof.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRz0AAAAASUVORK5CYII='));
    }

    private function approve()
    {
        $this->actingAs($this->admin)->post(route('admin.payments.fee'), ['service_type' => $this->application->service_type, 'fee' => '100.05'])->assertSessionHasNoErrors();
        $doc = app(DocumentIssuer::class)->issue($this->application);
        $doc->blockchainRecord()->create([
            'network' => 'sepolia',
            'tx_hash' => '0x'.str_repeat('a', 64),
            'recorded_at' => now(),
        ]);
        $this->assertSame(10005, $this->application->refresh()->total_due);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->admin->id, 'action' => 'service_fee_changed']);

        return $doc;
    }

    public function test_payment_lifecycle_and_private_proof(): void
    {
        $this->approve();
        $a = $this->application;
        $this->post(route('admin.payments.save'), ['name' => 'Mobile wallet', 'qr' => $this->image(), 'account_name' => 'Barangay', 'account_number' => '001234', 'instructions' => 'Scan to pay'])->assertSessionHasNoErrors();
        $this->get(route('admin.payments.settings'))->assertOk()->assertSee('001234');
        $this->get(route('admin.payments.qr'))->assertOk();
        $this->get(route('admin.payments.settings', ['tab' => 'fees']))->assertOk()->assertSee('Service fee');
        $this->get(route('admin.payments.settings', ['tab' => 'discounts']))->assertOk()->assertSee('Add discount');
        $this->post(route('admin.payments.discount'), ['name' => 'Senior', 'kind' => 'percent', 'value' => '20'])->assertSessionHasNoErrors();
        $this->post(route('admin.payments.apply', $a), ['amount' => 10005, 'discount_id' => Discount::firstOrFail()->id])->assertSessionHasNoErrors();
        $this->assertSame(8004, $a->refresh()->total_due);
        $this->get(route('admin.permits.show', $a))->assertOk()->assertSee('80.04');
        $url = route('citizen.payments.store', $a);
        $this->actingAs($this->citizen)->get(route('citizen.applications.show', $a))->assertOk()->assertSee('Pay Now');
        $this->post($url, ['option_id' => 1, 'revision' => 1, 'amount' => 10005, 'screenshot' => $this->image(), 'reference' => 'old'])->assertSessionHasErrors('payment');
        $this->post($url, ['option_id' => 1, 'revision' => 1, 'amount' => 8004, 'screenshot' => $this->image(), 'reference' => 'ab-123'])->assertSessionHasNoErrors();
        $first = Payment::firstOrFail();
        $this->getJson(route('citizen.payments.receipt', $first))->assertNotFound();
        $this->get(route('citizen.payments.sections.table'))->assertOk()
            ->assertSee('For Verification')->assertDontSee('View Receipt')->assertDontSee('Download PDF');
        Storage::disk('local')->assertExists($first->proof_path);
        $staff = User::factory()->create(['role' => 'staff', 'permissions' => ['permits.review']]);
        $this->actingAs($staff)->getJson(route('admin.payments.proof', $first))->assertForbidden();
        $staff->forceFill(['permissions' => ['permits.review', 'permits.payments']])->save();
        $this->getJson(route('admin.payments.settings'))->assertForbidden();
        $this->get(route('admin.payments.proof', $first))->assertOk();
        $this->get(route('admin.payments.index'))->assertOk()->assertSee('AB123');
        $this->get(route('admin.payments.index', ['search' => 'test resident', 'filter' => 'small']))
            ->assertOk()->assertSee('AB123');
        $this->get(route('admin.payments.index', ['filter' => 'large']))->assertOk()->assertDontSee('AB123');
        $this->post(route('admin.payments.review', $first), ['decision' => 'reject'])->assertSessionHasErrors('reason');
        $this->post(route('admin.payments.review', $first), ['decision' => 'reject', 'reason' => 'Unreadable image'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $staff->id, 'action' => 'payment_rejected']);
        $this->actingAs($this->citizen)->get(route('citizen.applications.show', $a))->assertSee('Unreadable image');
        $this->post($url, ['option_id' => 1, 'revision' => 1, 'amount' => 8004, 'screenshot' => $this->image(), 'reference' => 'AB123'])->assertSessionHasErrors('reference');
        $this->post($url, ['option_id' => 1, 'revision' => 1, 'amount' => 8004, 'screenshot' => $this->image(), 'reference' => '456'], ['Accept' => 'application/json'])->assertOk()->assertJson(['submitted' => true]);
        $second = Payment::latest('id')->firstOrFail();
        $this->actingAs($staff)->post(route('admin.payments.review', $first), ['decision' => 'approve'])->assertSessionHasErrors('payment');
        $this->post(route('admin.payments.review', $second), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertTrue($a->refresh()->paymentCleared());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $staff->id, 'action' => 'payment_approved']);
        $this->actingAs($this->admin)->get(route('admin.document-authentication.show', $a->issuedDocuments()->first()))->assertOk();
        $doc = $a->issuedDocuments()->firstOrFail();
        $this->post(route('admin.permits.release', $a), [
            'document_id' => $doc->id, 'release_method' => 'resident_pickup', 'beta_acknowledged' => 1,
        ])->assertSessionHas('success');
        $this->assertSame('resident_pickup', $doc->refresh()->release_method);
        $adminDownload = route('admin.payments.receipt', $second);
        $this->get($adminDownload)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload();
        $this->get(route('admin.permits.show', $a))->assertOk()
            ->assertSeeInOrder(['Payment successful', 'Cancel', $adminDownload, 'Download PDF'])
            ->assertDontSee('Download PDF receipt');
        $this->get(route('admin.payments.index', ['tab' => 'receipts']))->assertOk()
            ->assertSeeInOrder(['id="review-'.$second->id.'"', 'max-w-md', 'class="sr-only"', 'Payment receipt',
                'data-modal-close', 'Payment successful', $second->refresh()->receipt_number, 'Cancel', $adminDownload, 'Download PDF'], false)
            ->assertDontSee('Download PDF receipt')
            ->assertDontSee('mx-auto max-w-md rounded-xl border', false);
        $this->actingAs($this->citizen)->get(route('citizen.payments.panel', $a))->assertOk()->assertSee('Download PDF receipt');
        $receipt = $this->get(route('citizen.payments.receipt', $second))->assertOk()->assertDownload($second->receipt_number.'.pdf');
        $this->assertStringStartsWith('%PDF', $receipt->getContent());
        $print = route('citizen.payments.receipt', ['payment' => $second, 'print' => 1]);
        $this->get(route('citizen.documents.sections.table'))->assertOk()
            ->assertSee($a->reference_number)->assertDontSee('data-payment-panel', false);
        $this->get(route('citizen.payments.index'))->assertOk()->assertSee('Transaction History')
            ->assertSee(route('citizen.payments.sections.table'));
        $this->get(route('citizen.payments.index', ['full' => 1]))->assertOk()
            ->assertSeeInOrder([$second->receipt_number, 'View Receipt', 'Rejected', 'Payment successful',
                $second->receipt_number, 'Cancel', 'Download PDF'])
            ->assertDontSee($print)->assertDontSee('Download PDF receipt');
        $this->get(route('citizen.payments.sections.table'))->assertOk()
            ->assertSee('data-modal-open="receipt-'.$second->id.'"', false)
            ->assertSee('id="receipt-'.$second->id.'"', false)
            ->assertSee(route('citizen.payments.receipt', $second))
            ->assertDontSee(route('citizen.payments.receipt', $first));
        $preview = $this->get($print)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline', $preview->headers->get('Content-Disposition'));
        $this->actingAs(User::factory()->create(['role' => 'citizen']))->getJson(route('citizen.payments.receipt', $second))->assertNotFound();
        $this->getJson($print)->assertNotFound();
        $this->get(route('citizen.payments.sections.table'))->assertOk()
            ->assertSee('No payment transactions')->assertDontSee($second->receipt_number);
        $this->assertCount(3, Storage::disk('local')->allFiles('payments'));
    }

    public function test_unpaid_access_and_upload_validation(): void
    {
        $doc = $this->approve();
        $a = $this->application;
        $this->getJson(route('admin.document-authentication.show', $doc))->assertForbidden();
        $this->get(route('admin.document-authentication.index', ['document' => $doc->id]))->assertOk()->assertSee('Payment required')->assertDontSee('Open PDF');
        $this->postJson(route('admin.permits.print', $a))->assertForbidden();
        $this->post(route('admin.permits.release', $a), ['document_id' => $doc->id, 'release_method' => 'resident_pickup', 'beta_acknowledged' => 1])->assertSessionHas('error');
        $this->assertNull($doc->refresh()->release_method);
        $this->postJson(route('admin.payments.cash', $a), ['amount' => 10005])->assertForbidden();
        $url = route('citizen.payments.store', $a);
        $this->actingAs(User::factory()->create(['role' => 'citizen']))->postJson($url)->assertNotFound();
        $this->actingAs($this->citizen)->getJson(route('citizen.documents.preview', $a))->assertForbidden();
        $this->postJson(route('citizen.applications.print', $a))->assertForbidden();
        foreach ([UploadedFile::fake()->create('bad.pdf', 10), $this->image()->size(5121)] as $bad) {
            $this->post($url, ['option_id' => 1, 'revision' => 1, 'reference' => 'abc', 'amount' => 10005, 'screenshot' => $bad])->assertSessionHasErrors('screenshot');
        }
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_fees_are_snapshotted_and_free_services_remain_available(): void
    {
        $a = $this->application;
        app(DocumentIssuer::class)->issue($a);
        $this->assertTrue($a->refresh()->paymentCleared());
        $this->actingAs($this->admin)->post(route('admin.payments.fee'), ['service_type' => $a->service_type, 'fee' => '100'])->assertSessionHasNoErrors();
        $this->assertSame(0, $a->refresh()->total_due);
        $this->assertTrue($a->paymentCleared());
        $this->post(route('admin.payments.fee'), ['service_type' => $a->service_type, 'fee' => '-1'])->assertSessionHasErrors('fee');
        $this->post(route('admin.payments.discount'), ['name' => 'Invalid', 'kind' => 'percent', 'value' => 101])->assertSessionHasErrors('value');
    }

    public function test_only_current_enabled_methods_accept_proof_and_names_are_preserved(): void
    {
        $this->approve();
        $a = $this->application;
        $fields = ['account_name' => 'Barangay', 'account_number' => '001234', 'instructions' => 'Scan to pay'];
        foreach (['Bank QR', 'Mobile QR'] as $name) {
            $this->post(route('admin.payments.save'), $fields + ['qr' => $this->image(), 'name' => $name])->assertSessionHasNoErrors();
        }
        $this->post(route('admin.payments.toggle', 1), ['active' => 0, 'revision' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->citizen)->get(route('citizen.payments.panel', $a))->assertOk()->assertSee('Mobile QR')->assertDontSee('Bank QR');
        $this->get(route('citizen.documents', ['full' => 1]))->assertOk()->assertSee('data-payment-panel', false);
        $this->getJson(route('citizen.payments.qr', 1))->assertNotFound();
        $this->get(route('citizen.payments.qr', 2))->assertOk();
        $url = route('citizen.payments.store', $a);
        $data = ['amount' => 10005, 'reference' => 'abc123'];
        foreach ([[1, 1], [2, 99]] as [$method,$version]) {
            $this->post($url, $data + ['option_id' => $method, 'revision' => $version, 'screenshot' => $this->image()], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('payment');
        }
        $this->post($url, $data + ['option_id' => 2, 'revision' => 1, 'screenshot' => $this->image()], ['Accept' => 'application/json'])->assertOk();
        $payment = Payment::firstOrFail();
        $this->actingAs($this->admin)->post(route('admin.payments.save'), $fields + ['option_id' => 2, 'revision' => 1, 'name' => 'Renamed'])->assertSessionHasNoErrors();
        $this->get(route('admin.permits.show', $a))->assertOk()->assertSee('Mobile QR')->assertSee('Approve payment');
        $this->assertSame('Mobile QR', $payment->refresh()->methodLabel());
        $this->assertSame(2, $payment->payment_setting_id);
    }

    public function test_cash_is_recorded_once(): void
    {
        $this->approve();
        $a = $this->application;
        $a->update(['submission_channel' => 'walk_in']);
        $this->post(route('admin.payments.cash', $a), ['amount' => 10005])->assertSessionHasNoErrors();
        $this->post(route('admin.payments.cash', $a), ['amount' => 10005])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('payments', 1);
        $payment = Payment::firstOrFail();
        $this->assertNotNull($payment->receipt_number);
        $this->get(route('admin.payments.receipt', $payment))->assertOk()->assertDownload($payment->receipt_number.'.pdf');
        $this->assertTrue($a->refresh()->paymentCleared());
    }

    public function test_fixed_discount_cannot_make_total_negative(): void
    {
        $this->approve();
        $this->post(route('admin.payments.discount'), ['name' => 'Waiver', 'kind' => 'fixed', 'value' => '150'])->assertSessionHasNoErrors();
        $this->post(route('admin.payments.apply', $this->application), ['amount' => 10005, 'discount_id' => Discount::firstOrFail()->id])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->application->refresh()->total_due);
        $this->assertTrue($this->application->paymentCleared());
    }
}
