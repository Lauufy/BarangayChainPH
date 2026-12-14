<?php

namespace Tests\Support;

use App\Models\ServiceRequest;
use Illuminate\Support\Str;

trait WithWaivedFee
{
    protected function waiveFixtureFee(ServiceRequest $request): void
    {
        $request->payments()->forceCreate([
            'reference_number' => 'PAY-'.Str::ulid(),
            'amount' => '0.00', 'currency' => 'PHP', 'status' => 'waived',
            'waiver_reason' => 'Free service', 'waived_at' => now('UTC'),
        ]);
    }
}
