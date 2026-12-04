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
            'center_lat' => 6.55 + fake()->randomFloat(4, -0.1, 0.1),
            'center_lng' => 3.35 + fake()->randomFloat(4, -0.1, 0.1),
            'data_source' => 'E-Mora Sample Non-Official Seed Data',
            'verification_status' => 'source_verified',
        ];
    }
}
