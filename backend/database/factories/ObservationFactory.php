<?php

namespace Database\Factories;

use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Observation>
 */
class ObservationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'client_uuid' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'state_id' => State::factory(),
            'lga_id' => LocalGovernmentArea::factory(),
            'category' => 'process_observation',
            'urgency' => SeverityLevel::LOW,
            'description' => fake()->paragraph(),
            'original_captured_at' => now()->subMinutes(5),
            'received_at' => now(),
            'verification_status' => VerificationStatus::SUBMITTED,
            'is_internal_non_official' => true,
        ];
    }
}
