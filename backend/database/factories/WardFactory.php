<?php

namespace Database\Factories;

use App\Models\LocalGovernmentArea;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ward>
 */
class WardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'lga_id' => LocalGovernmentArea::factory(),
            'code' => 'WRD-'.fake()->unique()->numerify('####'),
            'name' => 'Ward '.fake()->word(),
            'center_lat' => 11.7562 + fake()->randomFloat(4, -0.05, 0.05),
            'center_lng' => 9.3389 + fake()->randomFloat(4, -0.05, 0.05),
            'data_source' => 'E-Mora Sample Non-Official Seed Data',
            'verification_status' => 'source_verified',
        ];
    }
}
