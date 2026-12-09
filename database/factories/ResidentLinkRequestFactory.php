<?php

namespace Database\Factories;

use App\Models\ResidentLinkRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ResidentLinkRequest> */
class ResidentLinkRequestFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory()->state(['role' => 'citizen']), 'status' => ResidentLinkRequest::PENDING];
    }
}
