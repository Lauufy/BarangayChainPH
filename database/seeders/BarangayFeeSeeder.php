<?php

namespace Database\Seeders;

use App\Models\Discount;
use App\Models\ServiceFee;
use App\Models\ServiceRequest;
use App\Services\AuditLogger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BarangayFeeSeeder extends Seeder
{
    public function run(AuditLogger $audit): void
    {
        $audit->withinBackgroundExecution(function () use ($audit) {
            DB::transaction(function () use ($audit) {
                foreach ([
                    ServiceRequest::COMMUNITY_TAX_CERTIFICATE => 1000,
                    ServiceRequest::BARANGAY_CLEARANCE => 6000,
                    ServiceRequest::CERTIFICATE_OF_RESIDENCY => 6000,
                    ServiceRequest::CERTIFICATE_OF_INDIGENCY => 0,
                ] as $type => $amount) {
                    $fee = ServiceFee::where('service_type', $type)->lockForUpdate()->firstOrNew();
                    $before = $fee->amount;
                    if ($before === $amount) {
                        continue;
                    }
                    $fee->fill(['service_type' => $type, 'amount' => $amount])->save();
                    $audit->log('service_fee_changed', $fee, ['amount' => $before], $fee->only('service_type', 'amount'));
                }

                $discount = Discount::where('name', Discount::SENIOR_CEDULA)->lockForUpdate()->firstOrNew();
                $before = $discount->only('kind', 'value', 'service_type', 'final_price');
                $discount->fill([
                    'name' => Discount::SENIOR_CEDULA,
                    'service_type' => ServiceRequest::COMMUNITY_TAX_CERTIFICATE,
                    'kind' => 'fixed', 'value' => Discount::SENIOR_PRICE, 'final_price' => true,
                ]);
                if ($discount->isDirty()) {
                    $discount->save();
                    $audit->log($discount->wasRecentlyCreated ? 'discount_created' : 'discount_updated', $discount, $before, $discount->only('name', 'kind', 'value', 'service_type', 'final_price'));
                }
            });
        });
    }
}
