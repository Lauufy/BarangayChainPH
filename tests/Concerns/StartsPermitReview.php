<?php

namespace Tests\Concerns;

use App\Models\ServiceRequest;
use App\Models\User;

trait StartsPermitReview
{
    private function startReview(User $reviewer, ServiceRequest $application): void
    {
        $this->actingAs($reviewer)
            ->post(route('admin.permits.start-review', $application))
            ->assertSessionHas('success');

        $application->refresh();
        $this->assertSame(ServiceRequest::PROCESSING, $application->status);
        $this->assertEquals($reviewer->id, $application->processed_by);
    }
}
