<?php

namespace Database\Factories;

use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<State>
 */
class StateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('??')),
            'name' => fake()->unique()->state().' State',
            'is_active' => true,
            'center_lat' => 6.5244,
            'center_lng' => 3.3792,
            'data_source' => 'E-Mora Sample Non-Official Seed Data',
            'verification_status' => 'source_verified',
        ];
    }
}
