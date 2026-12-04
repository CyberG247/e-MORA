<?php

namespace Database\Factories;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Models\Incident;
use App\Models\IncidentCategory;
use App\Models\LocalGovernmentArea;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Incident>
 */
class IncidentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'reference_code' => 'EMR-INC-2026-'.fake()->unique()->numerify('#####'),
            'client_uuid' => (string) Str::uuid(),
            'incident_category_id' => IncidentCategory::first()?->id ?? 1,
            'reporter_user_id' => User::factory(),
            'state_id' => State::factory(),
            'lga_id' => LocalGovernmentArea::factory(),
            'title' => fake()->sentence(6),
            'description' => fake()->paragraph(),
            'severity' => SeverityLevel::MEDIUM,
            'lifecycle_status' => IncidentLifecycleStatus::SUBMITTED,
            'verification_status' => VerificationStatus::SUBMITTED,
            'original_reported_at' => now()->subMinutes(5),
            'received_at' => now(),
            'sla_due_at' => now()->addHour(),
            'is_internal_non_official' => true,
        ];
    }
}
