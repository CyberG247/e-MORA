<?php

namespace Database\Factories;

use App\Models\LocalGovernmentArea;
use App\Models\ObserverProfile;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ObserverProfile>
 */
class ObserverProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'observer_code' => 'EMR-JG-'.fake()->unique()->numerify('####'),
            'state_id' => State::factory(),
            'lga_id' => LocalGovernmentArea::factory(),
            'training_status' => 'completed',
            'operational_status' => 'active',
            'emergency_contact_encrypted' => '+2348099990000',
            'onboarded_at' => now(),
            'approved_at' => now(),
        ];
    }
}
