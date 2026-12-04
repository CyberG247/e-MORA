<?php

namespace App\Domains\Observations;

use App\Domains\Audit\AuditService;
use App\Domains\Audit\CorrelationContext;
use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Compliance\VerificationStateMachine;
use App\Models\Observation;
use App\Models\ReviewRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ObservationService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly CorrelationContext $correlation,
        private readonly VerificationStateMachine $stateMachine
    ) {
    }

    /**
     * Submit an observation idempotently via client_uuid.
     *
     * @param  array<string, mixed>  $data
     * @return array{observation: Observation, deduplicated: bool}
     */
    public function submit(User $actor, array $data): array
    {
        $clientUuid = (string) ($data['client_uuid'] ?? Str::uuid());

        $existing = Observation::query()->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            return ['observation' => $existing, 'deduplicated' => true];
        }

        $observation = DB::transaction(function () use ($actor, $data, $clientUuid): Observation {
            $profile = $actor->observerProfile;
            $consent = (bool) ($data['location_consent_granted'] ?? false);

            $obs = Observation::query()->create([
                'public_id' => (string) Str::uuid(),
                'client_uuid' => $clientUuid,
                'observer_profile_id' => $profile?->id,
                'user_id' => $actor->id,
                'state_id' => $data['state_id'] ?? $profile?->state_id ?? $actor->assigned_state_id,
                'lga_id' => $data['lga_id'] ?? $profile?->lga_id ?? $actor->assigned_lga_id,
                'ward_id' => $data['ward_id'] ?? $profile?->ward_id ?? $actor->assigned_ward_id,
                'polling_unit_id' => $data['polling_unit_id'] ?? $profile?->polling_unit_id,
                'category' => (string) $data['category'],
                'urgency' => $data['urgency'] ?? SeverityLevel::LOW->value,
                'description' => (string) $data['description'],
                'original_captured_at' => $data['original_captured_at'] ?? now(),
                'received_at' => now(),
                'latitude' => $consent ? ($data['latitude'] ?? null) : null,
                'longitude' => $consent ? ($data['longitude'] ?? null) : null,
                'location_consent_granted' => $consent,
                'verification_status' => VerificationStatus::SUBMITTED,
                'is_internal_non_official' => true,
            ]);

            $this->audit->record('observation.submitted', $actor, $obs, null, [
                'client_uuid' => $obs->client_uuid,
                'lga_id' => $obs->lga_id,
                'verification_status' => $obs->verification_status->value,
            ]);

            return $obs;
        });

        return ['observation' => $observation, 'deduplicated' => false];
    }

    public function review(
        Observation $observation,
        User $reviewer,
        VerificationStatus $newStatus,
        string $decision,
        string $rationale
    ): Observation {
        return DB::transaction(function () use ($observation, $reviewer, $newStatus, $decision, $rationale): Observation {
            $previous = $observation->verification_status;
            $this->stateMachine->assertCanTransitionVerification($previous, $newStatus, $reviewer);

            $observation->update([
                'verification_status' => $newStatus,
            ]);

            ReviewRecord::query()->create([
                'reviewable_type' => Observation::class,
                'reviewable_id' => $observation->id,
                'reviewer_user_id' => $reviewer->id,
                'previous_status' => $previous->value,
                'new_status' => $newStatus->value,
                'decision' => $decision,
                'rationale' => $rationale,
                'ai_advisory_referenced' => false,
                'correlation_id' => $this->correlation->get(),
                'created_at' => now(),
            ]);

            $this->audit->record(
                'observation.reviewed',
                $reviewer,
                $observation,
                ['verification_status' => $previous->value],
                ['verification_status' => $newStatus->value, 'decision' => $decision]
            );

            return $observation->fresh();
        });
    }
}
