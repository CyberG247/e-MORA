<?php

namespace App\Domains\Incidents;

use App\Domains\Audit\AuditService;
use App\Domains\Compliance\Enums\AccountStatus;
use App\Domains\Compliance\Enums\GeoCoordinateTier;
use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Geography\GeographicScopeService;
use App\Models\EmergencyAlert;
use App\Models\Incident;
use App\Models\IncidentCategory;
use App\Models\LocalGovernmentArea;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EmergencyAlertService
{
    public function __construct(
        private readonly IncidentService $incidents,
        private readonly AuditService $audit,
        private readonly GeographicScopeService $scope
    ) {
    }

    /**
     * Trigger an emergency SOS alert idempotently via client_uuid, creating a critical incident,
     * audit log entry, and database priority notifications for scoped Control Room responders.
     *
     * @param  array<string, mixed>  $data
     * @return array{alert: EmergencyAlert, incident: Incident, deduplicated: bool}
     */
    public function trigger(User $actor, array $data): array
    {
        $clientUuid = (string) ($data['client_uuid'] ?? Str::uuid());

        $existingIncident = Incident::query()
            ->with('emergencyAlert')
            ->where('client_uuid', $clientUuid)
            ->first();

        if ($existingIncident && $existingIncident->emergencyAlert) {
            return [
                'alert' => $existingIncident->emergencyAlert->load([
                    'incident',
                    'reporter:id,public_id,name,phone',
                    'observerProfile:id,observer_code',
                    'lga:id,name',
                    'ward:id,name',
                    'pollingUnit:id,code,name',
                ]),
                'incident' => $existingIncident,
                'deduplicated' => true,
            ];
        }

        $emergencyType = (string) $data['emergency_type'];
        $typeLabel = EmergencyAlert::TYPES[$emergencyType] ?? 'Critical Election Emergency';

        $category = IncidentCategory::query()
            ->where('slug', 'emergency-violence-disruption')
            ->first()
            ?? IncidentCategory::query()->where('slug', 'public-safety-concern')->first()
            ?? IncidentCategory::query()->firstOrFail();

        [$stateId, $lgaId, $wardId, $pollingUnitId] = $this->resolveGeography($actor, $data);

        $description = trim((string) ($data['description'] ?? ''));
        if ($description === '') {
            $description = "URGENT SOS: Polling agent reported {$typeLabel}. Immediate Control Room coordination requested (unverified field SOS).";
        }

        $consent = (bool) ($data['location_consent_granted'] ?? false);

        $incidentResult = $this->incidents->report($actor, [
            'client_uuid' => $clientUuid,
            'incident_category_id' => $category->id,
            'state_id' => $stateId,
            'lga_id' => $lgaId,
            'ward_id' => $wardId,
            'polling_unit_id' => $pollingUnitId,
            'title' => "[EMERGENCY SOS] {$typeLabel}",
            'description' => $description,
            'severity' => SeverityLevel::CRITICAL->value,
            'immediate_safety_concern' => true,
            'requested_response' => (string) ($data['requested_response'] ?? 'Immediate Control Room priority escalation and observer safety check.'),
            'location_consent_granted' => $consent,
            'latitude' => $consent ? ($data['latitude'] ?? null) : null,
            'longitude' => $consent ? ($data['longitude'] ?? null) : null,
            'original_reported_at' => $data['original_reported_at'] ?? now(),
        ]);

        /** @var Incident $incident */
        $incident = $incidentResult['incident'];

        $alert = DB::transaction(function () use ($actor, $incident, $emergencyType, $description): EmergencyAlert {
            $alert = EmergencyAlert::query()->create([
                'public_id' => (string) Str::uuid(),
                'incident_id' => $incident->id,
                'reporter_user_id' => $actor->id,
                'observer_profile_id' => $actor->observerProfile?->id,
                'state_id' => $incident->state_id,
                'lga_id' => $incident->lga_id,
                'ward_id' => $incident->ward_id,
                'polling_unit_id' => $incident->polling_unit_id,
                'emergency_type' => $emergencyType,
                'priority' => 'emergency',
                'status' => 'active',
                'summary' => $description,
                'latitude' => $incident->latitude,
                'longitude' => $incident->longitude,
                'location_consent_granted' => $incident->location_consent_granted,
                'triggered_at' => now(),
                'is_internal_non_official' => true,
            ]);

            $this->audit->record('emergency.sos_triggered', $actor, $alert, null, [
                'incident_reference' => $incident->reference_code,
                'emergency_type' => $emergencyType,
                'lga_id' => $alert->lga_id,
                'ward_id' => $alert->ward_id,
                'polling_unit_id' => $alert->polling_unit_id,
            ]);

            return $alert;
        });

        $alert->load([
            'incident',
            'reporter:id,public_id,name,phone',
            'observerProfile:id,observer_code',
            'lga:id,name',
            'ward:id,name',
            'pollingUnit:id,code,name',
        ]);

        $this->dispatchPriorityNotifications($alert, $incident, $actor, $typeLabel);

        return [
            'alert' => $alert,
            'incident' => $incident,
            'deduplicated' => false,
        ];
    }

    /**
     * Return active alerts strictly scoped to the requesting user, with coordinate redaction applied.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function activeAlertsFor(User $user): Collection
    {
        $tier = $this->scope->coordinateTierFor($user);

        return EmergencyAlert::query()
            ->with([
                'incident:id,public_id,reference_code,title,severity,lifecycle_status,verification_status',
                'reporter:id,name,phone',
                'observerProfile:id,observer_code',
                'lga:id,name',
                'ward:id,name,center_lat,center_lng',
                'pollingUnit:id,code,name',
            ])
            ->forUser($user)
            ->where('status', 'active')
            ->latest('triggered_at')
            ->limit(20)
            ->get()
            ->map(function (EmergencyAlert $alert) use ($tier): array {
                $lat = null;
                $lng = null;

                if ($tier === GeoCoordinateTier::EXACT) {
                    $lat = $alert->latitude;
                    $lng = $alert->longitude;
                } elseif ($tier === GeoCoordinateTier::WARD_CENTROID) {
                    $lat = $alert->ward?->center_lat !== null ? (float) $alert->ward->center_lat : null;
                    $lng = $alert->ward?->center_lng !== null ? (float) $alert->ward->center_lng : null;
                }

                return [
                    'public_id' => $alert->public_id,
                    'incident_id' => $alert->incident_id,
                    'incident_public_id' => $alert->incident?->public_id,
                    'reference_code' => $alert->incident?->reference_code,
                    'emergency_type' => $alert->emergency_type,
                    'type_label' => $alert->typeLabel(),
                    'priority' => $alert->priority,
                    'status' => $alert->status,
                    'summary' => $alert->summary,
                    'lga_name' => $alert->lga?->name,
                    'ward_name' => $alert->ward?->name,
                    'polling_unit_name' => $alert->pollingUnit?->name,
                    'polling_unit_code' => $alert->pollingUnit?->code,
                    'reporter_name' => $alert->reporter?->name,
                    'reporter_phone' => $alert->reporter?->phone,
                    'observer_code' => $alert->observerProfile?->observer_code,
                    'coordinate_precision' => $tier->value,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'triggered_at' => $alert->triggered_at?->toIso8601String(),
                    'triggered_ago' => $alert->triggered_at?->diffForHumans(),
                    'is_internal_non_official' => true,
                ];
            })
            ->values();
    }

    public function acknowledge(EmergencyAlert $alert, User $actor, ?string $notes = null): EmergencyAlert
    {
        if (
            $actor->hasRole('auditor')
            || ! ($actor->can('incidents.update') || $actor->can('incidents.review') || $actor->can('incidents.assign'))
            || ! $this->scope->canAccessRecord($actor, $alert)
        ) {
            throw new AuthorizationException('You are not authorised to acknowledge this emergency alert.');
        }

        if ($alert->status === 'acknowledged') {
            return $alert->fresh(['incident', 'acknowledgedBy']);
        }

        return DB::transaction(function () use ($alert, $actor, $notes): EmergencyAlert {
            $previousStatus = $alert->status;

            $alert->update([
                'status' => 'acknowledged',
                'acknowledged_by_user_id' => $actor->id,
                'acknowledged_at' => now(),
                'acknowledgment_notes' => $notes ?: 'Control Room acknowledged emergency SOS and silenced active alarm.',
            ]);

            if ($alert->incident) {
                $this->incidents->addComment(
                    $alert->incident,
                    $actor,
                    'Control Room acknowledged Emergency SOS alert'.($notes ? ": {$notes}" : '.'),
                    'internal'
                );
            }

            $this->audit->record(
                'emergency.sos_acknowledged',
                $actor,
                $alert,
                ['status' => $previousStatus],
                ['status' => 'acknowledged', 'notes' => $notes]
            );

            return $alert->fresh(['incident', 'acknowledgedBy', 'lga', 'ward', 'pollingUnit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0:int, 1:int, 2:?int, 3:?int}
     */
    private function resolveGeography(User $actor, array $data): array
    {
        $profile = $actor->observerProfile;
        $requestedPu = ! empty($data['polling_unit_id'])
            ? PollingUnit::query()->with('ward.lga')->find((int) $data['polling_unit_id'])
            : null;
        $requestedWard = ! empty($data['ward_id'])
            ? Ward::query()->with('lga')->find((int) $data['ward_id'])
            : null;
        $requestedLga = ! empty($data['lga_id'])
            ? LocalGovernmentArea::query()->find((int) $data['lga_id'])
            : null;

        if ($actor->hasRole('field_observer')) {
            $stateId = $profile?->state_id ?? $actor->assigned_state_id ?? State::query()->value('id');
            $lgaId = $profile?->lga_id ?? $actor->assigned_lga_id ?? $requestedLga?->id ?? $requestedPu?->ward?->lga_id;
            $wardId = $profile?->ward_id ?? $actor->assigned_ward_id ?? $requestedWard?->id ?? $requestedPu?->ward_id;
            $pollingUnitId = ($requestedPu && (! $lgaId || (int) $requestedPu->ward?->lga_id === (int) $lgaId))
                ? $requestedPu->id
                : $profile?->polling_unit_id;

            if (! $lgaId) {
                $lgaId = LocalGovernmentArea::query()->where('state_id', $stateId)->value('id');
            }

            return [(int) $stateId, (int) $lgaId, $wardId ? (int) $wardId : null, $pollingUnitId ? (int) $pollingUnitId : null];
        }

        if ($actor->hasRole('lga_coordinator') || $actor->hasRole('ward_coordinator')) {
            $stateId = $actor->assigned_state_id ?? State::query()->value('id');
            $lgaId = $actor->assigned_lga_id ?? $requestedPu?->ward?->lga_id ?? $requestedLga?->id;
            $wardId = $actor->hasRole('ward_coordinator')
                ? $actor->assigned_ward_id
                : ($requestedWard && (int) $requestedWard->lga_id === (int) $lgaId ? $requestedWard->id : $requestedPu?->ward_id);
            $pollingUnitId = ($requestedPu && (int) $requestedPu->ward?->lga_id === (int) $lgaId)
                ? $requestedPu->id
                : null;

            return [(int) $stateId, (int) $lgaId, $wardId ? (int) $wardId : null, $pollingUnitId ? (int) $pollingUnitId : null];
        }

        $lgaId = $requestedPu?->ward?->lga_id ?? $requestedWard?->lga_id ?? $requestedLga?->id ?? $actor->assigned_lga_id;
        $stateId = $requestedPu?->ward?->lga?->state_id
            ?? $requestedWard?->lga?->state_id
            ?? $requestedLga?->state_id
            ?? $actor->assigned_state_id
            ?? State::query()->value('id');

        if (! $lgaId) {
            $lgaId = LocalGovernmentArea::query()->where('state_id', $stateId)->value('id');
        }

        $wardId = $requestedPu?->ward_id ?? $requestedWard?->id ?? $actor->assigned_ward_id;
        $pollingUnitId = $requestedPu?->id;

        return [(int) $stateId, (int) $lgaId, $wardId ? (int) $wardId : null, $pollingUnitId ? (int) $pollingUnitId : null];
    }

    private function dispatchPriorityNotifications(
        EmergencyAlert $alert,
        Incident $incident,
        User $actor,
        string $typeLabel
    ): void {
        $candidates = User::query()
            ->where('account_status', AccountStatus::ACTIVE->value)
            ->whereHas('roles', function ($q): void {
                $q->whereIn('name', [
                    'super_admin',
                    'state_director',
                    'control_room_manager',
                    'incident_response_officer',
                    'lga_coordinator',
                    'ward_coordinator',
                ]);
            })
            ->with('roles:id,name')
            ->get();

        $recipients = $candidates->filter(function (User $user) use ($alert): bool {
            if ($user->hasRole('super_admin')) {
                return true;
            }
            if ($user->hasAnyRole(['state_director', 'control_room_manager', 'incident_response_officer'])) {
                return (int) $user->assigned_state_id === (int) $alert->state_id;
            }
            if ($user->hasRole('lga_coordinator')) {
                return (int) $user->assigned_lga_id === (int) $alert->lga_id;
            }
            if ($user->hasRole('ward_coordinator')) {
                return $alert->ward_id !== null && (int) $user->assigned_ward_id === (int) $alert->ward_id;
            }

            return false;
        })->values();

        if ($recipients->isEmpty()) {
            return;
        }

        $locationParts = array_filter([
            $alert->lga?->name,
            $alert->ward?->name,
            $alert->pollingUnit ? ($alert->pollingUnit->name.' ('.$alert->pollingUnit->code.')') : null,
        ]);
        $locationText = $locationParts ? implode(' / ', $locationParts) : 'Jigawa State';

        Notification::make()
            ->title("EMERGENCY SOS: {$typeLabel}")
            ->body("{$incident->reference_code} • {$locationText} — Reported by {$actor->name}. Unverified field SOS requiring immediate attention.")
            ->danger()
            ->icon('heroicon-o-bell-alert')
            ->sendToDatabase($recipients);
    }
}
