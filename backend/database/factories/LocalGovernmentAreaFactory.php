<?php

namespace Database\Factories;

use App\Models\LocalGovernmentArea;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LocalGovernmentArea>
 */
class LocalGovernmentAreaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'state_id' => State::factory(),
            'code' => 'LGA-'.fake()->unique()->numerify('###'),
            'name' => fake()->unique()->city(),
            'center_lat' => 11.7562 + fake()->randomFloat(4, -0.2, 0.2),
            'center_lng' => 9.3389 + fake()->randomFloat(4, -0.2, 0.2),
            'data_source' => 'E-Mora Sample Non-Official Seed Data',
            'verification_status' => 'source_verified',
        ];
    }
}
