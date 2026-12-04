<?php

namespace Database\Factories;

use App\Models\PollingUnit;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PollingUnit>
 */
class PollingUnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ward_id' => Ward::factory(),
            'code' => 'PU-'.fake()->unique()->numerify('#####'),
            'name' => fake()->streetName().' Primary School',
            'latitude' => 6.55 + fake()->randomFloat(5, -0.02, 0.02),
            'longitude' => 3.35 + fake()->randomFloat(5, -0.02, 0.02),
            'data_source' => 'E-Mora Sample Non-Official Seed Data',
            'verification_status' => 'source_verified',
            'is_active' => true,
        ];
    }
}
