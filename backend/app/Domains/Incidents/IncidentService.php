<?php

namespace App\Domains\Incidents;

use App\Domains\Audit\AuditService;
use App\Domains\Audit\CorrelationContext;
use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Compliance\Exceptions\InvalidStateTransitionException;
use App\Domains\Compliance\VerificationStateMachine;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentCategory;
use App\Models\IncidentComment;
use App\Models\IncidentStatusHistory;
use App\Models\ReviewRecord;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class IncidentService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly CorrelationContext $correlation,
        private readonly VerificationStateMachine $stateMachine
    ) {
    }

    /**
     * Report an incident idempotently via client_uuid.
     *
     * @param  array<string, mixed>  $data
     * @return array{incident: Incident, deduplicated: bool}
     */
    public function report(User $actor, array $data): array
    {
        $clientUuid = (string) ($data['client_uuid'] ?? Str::uuid());

        $existing = Incident::query()->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            return ['incident' => $existing, 'deduplicated' => true];
        }

        $incident = DB::transaction(function () use ($actor, $data, $clientUuid): Incident {
            $category = IncidentCategory::query()->findOrFail($data['incident_category_id']);
            $profile = $actor->observerProfile;
            $consent = (bool) ($data['location_consent_granted'] ?? false);
            $nextNumber = (int) (Incident::query()->max('id') ?? 0) + 1;
            $referenceCode = sprintf('EMR-INC-%s-%05d', now()->format('Y'), $nextNumber);

            $incident = Incident::query()->create([
                'public_id' => (string) Str::uuid(),
                'reference_code' => $referenceCode,
                'client_uuid' => $clientUuid,
                'incident_category_id' => $category->id,
                'reporter_user_id' => $actor->id,
                'observer_profile_id' => $profile?->id,
                'state_id' => $data['state_id'] ?? $profile?->state_id ?? $actor->assigned_state_id,
                'lga_id' => $data['lga_id'] ?? $profile?->lga_id ?? $actor->assigned_lga_id,
                'ward_id' => $data['ward_id'] ?? $profile?->ward_id ?? $actor->assigned_ward_id,
                'polling_unit_id' => $data['polling_unit_id'] ?? $profile?->polling_unit_id,
                'title' => (string) $data['title'],
                'description' => (string) $data['description'],
                'severity' => $data['severity'] ?? $category->default_severity->value,
                'lifecycle_status' => IncidentLifecycleStatus::SUBMITTED,
                'verification_status' => VerificationStatus::SUBMITTED,
                'people_affected_aggregate' => $data['people_affected_aggregate'] ?? null,
                'immediate_safety_concern' => (bool) ($data['immediate_safety_concern'] ?? false),
                'requested_response' => $data['requested_response'] ?? null,
                'latitude' => $consent ? ($data['latitude'] ?? null) : null,
                'longitude' => $consent ? ($data['longitude'] ?? null) : null,
                'location_consent_granted' => $consent,
                'original_reported_at' => $data['original_reported_at'] ?? now(),
                'received_at' => now(),
                'sla_due_at' => now()->addMinutes($category->default_sla_minutes),
                'is_internal_non_official' => true,
            ]);

            IncidentStatusHistory::query()->create([
                'incident_id' => $incident->id,
                'changed_by_user_id' => $actor->id,
                'from_lifecycle_status' => null,
                'to_lifecycle_status' => IncidentLifecycleStatus::SUBMITTED->value,
                'from_verification_status' => null,
                'to_verification_status' => VerificationStatus::SUBMITTED->value,
                'reason' => 'Initial report submitted.',
                'correlation_id' => $this->correlation->get(),
                'created_at' => now(),
            ]);

            $this->audit->record('incident.reported', $actor, $incident, null, [
                'reference_code' => $incident->reference_code,
                'severity' => $incident->severity->value,
                'lga_id' => $incident->lga_id,
            ]);

            return $incident;
        });

        return ['incident' => $incident, 'deduplicated' => false];
    }

    public function assign(Incident $incident, User $assignee, User $assigner, ?string $notes = null): IncidentAssignment
    {
        return DB::transaction(function () use ($incident, $assignee, $assigner, $notes): IncidentAssignment {
            IncidentAssignment::query()
                ->where('incident_id', $incident->id)
                ->where('is_active', true)
                ->update(['is_active' => false, 'unassigned_at' => now()]);

            $assignment = IncidentAssignment::query()->create([
                'incident_id' => $incident->id,
                'assigned_to_user_id' => $assignee->id,
                'assigned_by_user_id' => $assigner->id,
                'role_context' => $assignee->getRoleNames()->first() ?? 'incident_response_officer',
                'assigned_at' => now(),
                'is_active' => true,
                'notes' => $notes,
            ]);

            if ($incident->lifecycle_status === IncidentLifecycleStatus::SUBMITTED
                || $incident->lifecycle_status === IncidentLifecycleStatus::RECEIVED) {
                $fromLifecycle = $incident->lifecycle_status;
                $this->stateMachine->assertCanTransitionLifecycle($fromLifecycle, IncidentLifecycleStatus::ASSIGNED);

                $incident->update(['lifecycle_status' => IncidentLifecycleStatus::ASSIGNED]);

                IncidentStatusHistory::query()->create([
                    'incident_id' => $incident->id,
                    'changed_by_user_id' => $assigner->id,
                    'from_lifecycle_status' => $fromLifecycle->value,
                    'to_lifecycle_status' => IncidentLifecycleStatus::ASSIGNED->value,
                    'from_verification_status' => $incident->verification_status->value,
                    'to_verification_status' => $incident->verification_status->value,
                    'reason' => "Assigned to {$assignee->name}",
                    'correlation_id' => $this->correlation->get(),
                    'created_at' => now(),
                ]);
            }

            $this->audit->record('incident.assigned', $assigner, $incident, null, [
                'assigned_to_user_id' => $assignee->id,
            ]);

            return $assignment;
        });
    }

    public function transition(
        Incident $incident,
        User $actor,
        ?IncidentLifecycleStatus $toLifecycle,
        ?VerificationStatus $toVerification,
        string $reason,
        ?string $resolutionNotes = null
    ): Incident {
        return DB::transaction(function () use (
            $incident,
            $actor,
            $toLifecycle,
            $toVerification,
            $reason,
            $resolutionNotes
        ): Incident {
            $fromLifecycle = $incident->lifecycle_status;
            $fromVerification = $incident->verification_status;
            $targetLifecycle = $toLifecycle ?? $fromLifecycle;
            $targetVerification = $toVerification ?? $fromVerification;

            $this->stateMachine->assertCanTransitionLifecycle($fromLifecycle, $targetLifecycle);
            $this->stateMachine->assertCanTransitionVerification($fromVerification, $targetVerification, $actor);

            // Enforce dual-control closure approval.
            if ($targetLifecycle === IncidentLifecycleStatus::CLOSED || $targetVerification === VerificationStatus::CLOSED) {
                if (! $actor->can('incidents.close.approve')) {
                    throw new AuthorizationException('Closure approval permission is required to close an incident.');
                }

                $proposerId = $incident->statusHistories()
                    ->where('to_lifecycle_status', IncidentLifecycleStatus::RESOLVED->value)
                    ->latest('id')
                    ->value('changed_by_user_id');

                if ((int) $incident->reporter_user_id === (int) $actor->id || ($proposerId !== null && (int) $proposerId === (int) $actor->id)) {
                    throw new InvalidStateTransitionException(
                        'Dual-control policy prevents the reporter or resolution proposer from unilaterally approving final closure.'
                    );
                }
            }

            $updates = [
                'lifecycle_status' => $targetLifecycle,
                'verification_status' => $targetVerification,
            ];

            if ($targetLifecycle === IncidentLifecycleStatus::RESOLVED) {
                $updates['resolved_at'] = now();
                $updates['resolution_notes'] = $resolutionNotes ?? $reason;
            }

            if ($targetLifecycle === IncidentLifecycleStatus::CLOSED) {
                $updates['closure_approved_by'] = $actor->id;
                $updates['closure_approved_at'] = now();
                if ($resolutionNotes) {
                    $updates['resolution_notes'] = $resolutionNotes;
                }
            }

            $incident->update($updates);

            IncidentStatusHistory::query()->create([
                'incident_id' => $incident->id,
                'changed_by_user_id' => $actor->id,
                'from_lifecycle_status' => $fromLifecycle->value,
                'to_lifecycle_status' => $targetLifecycle->value,
                'from_verification_status' => $fromVerification->value,
                'to_verification_status' => $targetVerification->value,
                'reason' => $reason,
                'correlation_id' => $this->correlation->get(),
                'created_at' => now(),
            ]);

            if ($fromVerification !== $targetVerification) {
                ReviewRecord::query()->create([
                    'reviewable_type' => Incident::class,
                    'reviewable_id' => $incident->id,
                    'reviewer_user_id' => $actor->id,
                    'previous_status' => $fromVerification->value,
                    'new_status' => $targetVerification->value,
                    'decision' => $targetVerification === VerificationStatus::CLOSED ? 'close' : 'verify',
                    'rationale' => $reason,
                    'ai_advisory_referenced' => false,
                    'correlation_id' => $this->correlation->get(),
                    'created_at' => now(),
                ]);
            }

            $this->audit->record(
                'incident.transitioned',
                $actor,
                $incident,
                [
                    'lifecycle_status' => $fromLifecycle->value,
                    'verification_status' => $fromVerification->value,
                ],
                [
                    'lifecycle_status' => $targetLifecycle->value,
                    'verification_status' => $targetVerification->value,
                    'reason' => $reason,
                ]
            );

            return $incident->fresh();
        });
    }

    public function addComment(Incident $incident, User $author, string $body, string $visibility = 'internal'): IncidentComment
    {
        return DB::transaction(function () use ($incident, $author, $body, $visibility): IncidentComment {
            $comment = IncidentComment::query()->create([
                'incident_id' => $incident->id,
                'user_id' => $author->id,
                'visibility' => $visibility,
                'body' => $body,
            ]);

            $this->audit->record('incident.comment_added', $author, $incident, null, [
                'comment_id' => $comment->id,
                'visibility' => $visibility,
            ]);

            return $comment;
        });
    }
}
