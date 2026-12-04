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
            'center_lat' => 12.2280,
            'center_lng' => 9.5616,
            'data_source' => 'E-Mora Jigawa State Non-Official Sample Seed Data',
            'verification_status' => 'source_verified',
        ];
    }
}
