<?php

namespace App\Domains\Geography;

use App\Domains\Compliance\Enums\GeoCoordinateTier;
use App\Models\Incident;
use App\Models\LocalGovernmentArea;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\User;

class GisService
{
    public function __construct(private readonly GeographicScopeService $scope)
    {
    }

    /**
     * Build a GeoJSON FeatureCollection respecting role coordinate precision tiers.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function incidentsGeoJson(User $user, array $filters = []): array
    {
        $tier = $this->scope->coordinateTierFor($user);

        if ($tier === GeoCoordinateTier::NONE) {
            throw new AuthorizationException('Your role is not authorised to access operational GIS feeds.');
        }

        $query = Incident::query()
            ->with([
                'lga:id,name,center_lat,center_lng',
                'ward:id,name,center_lat,center_lng',
                'pollingUnit:id,code,name,latitude,longitude',
                'category:id,name',
                'emergencyAlert:id,incident_id,emergency_type,status',
            ])
            ->forUser($user);

        if (! empty($filters['lga_id'])) {
            $query->where('lga_id', (int) $filters['lga_id']);
        }
        if (! empty($filters['ward_id'])) {
            $query->where('ward_id', (int) $filters['ward_id']);
        }
        if (! empty($filters['severity'])) {
            $query->where('severity', (string) $filters['severity']);
        }

        if ($tier === GeoCoordinateTier::LGA_AGGREGATE) {
            $counts = (clone $query)->selectRaw('lga_id, COUNT(*) as incident_count')->groupBy('lga_id')->pluck('incident_count', 'lga_id');
            $lgas = LocalGovernmentArea::query()->whereIn('id', $counts->keys())->get();

            $features = $lgas->map(fn (LocalGovernmentArea $lga) => [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) ($lga->center_lng ?? 0), (float) ($lga->center_lat ?? 0)],
                ],
                'properties' => [
                    'lga_id' => $lga->id,
                    'lga_name' => $lga->name,
                    'incident_count' => (int) ($counts[$lga->id] ?? 0),
                    'coordinate_precision' => GeoCoordinateTier::LGA_AGGREGATE->value,
                ],
            ])->values()->all();

            return [
                'type' => 'FeatureCollection',
                'precision_tier' => $tier->value,
                'features' => $features,
            ];
        }

        $incidents = $query->limit(500)->get();

        $features = $incidents->map(function (Incident $incident) use ($tier): array {
            if ($tier === GeoCoordinateTier::EXACT) {
                $lat = $incident->latitude ?? $incident->pollingUnit?->latitude ?? $incident->ward?->center_lat ?? $incident->lga?->center_lat;
                $lng = $incident->longitude ?? $incident->pollingUnit?->longitude ?? $incident->ward?->center_lng ?? $incident->lga?->center_lng;
            } else {
                // WARD_CENTROID tier explicitly redacts exact observer/incident GPS coordinates.
                $lat = $incident->ward?->center_lat ?? $incident->lga?->center_lat;
                $lng = $incident->ward?->center_lng ?? $incident->lga?->center_lng;
            }

            $alert = $incident->emergencyAlert;

            return [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) ($lng ?? 0), (float) ($lat ?? 0)],
                ],
                'properties' => [
                    'public_id' => $incident->public_id,
                    'reference_code' => $incident->reference_code,
                    'category' => $incident->category?->name,
                    'severity' => $incident->severity->value,
                    'lifecycle_status' => $incident->lifecycle_status->value,
                    'verification_status' => $incident->verification_status->value,
                    'lga_name' => $incident->lga?->name,
                    'ward_name' => $incident->ward?->name,
                    'polling_unit_name' => $incident->pollingUnit?->name,
                    'is_emergency_sos' => $alert !== null,
                    'emergency_type' => $alert?->emergency_type,
                    'emergency_status' => $alert?->status,
                    'coordinate_precision' => $tier->value,
                ],
            ];
        })->values()->all();

        return [
            'type' => 'FeatureCollection',
            'precision_tier' => $tier->value,
            'features' => $features,
        ];
    }

    public function geographyMapData(User $user, array $filters = []): array
    {
        $tier = $this->scope->coordinateTierFor($user);

        if ($tier === GeoCoordinateTier::NONE) {
            return [
                'precision_tier' => $tier->value,
                'summary' => [
                    'lgas' => 0,
                    'wards' => 0,
                    'polling_units' => 0,
                ],
                'lgas' => [],
                'wards' => [],
                'polling_units' => [],
            ];
        }

        $lgaQuery = \App\Models\LocalGovernmentArea::query()
            ->whereNull('deleted_at')
            ->orderBy('name');

        if ($this->scope->hasGlobalAccess($user)) {
            // Unrestricted across states
        } elseif ($this->scope->hasStateWideAccess($user)) {
            $user->assigned_state_id
                ? $lgaQuery->where('state_id', $user->assigned_state_id)
                : $lgaQuery->whereRaw('1 = 0');
        } elseif ($user->hasRole('lga_coordinator') || $user->hasRole('ward_coordinator')) {
            $user->assigned_lga_id
                ? $lgaQuery->where('id', $user->assigned_lga_id)
                : $lgaQuery->whereRaw('1 = 0');
        } else {
            $lgaQuery->whereRaw('1 = 0');
        }

        if (! empty($filters['lga_id'])) {
            $lgaQuery->where('id', (int) $filters['lga_id']);
        }

        $lgas = $lgaQuery->get(['id', 'code', 'name', 'center_lat', 'center_lng']);
        $allowedLgaIds = $lgas->pluck('id')->all();

        if ($allowedLgaIds === []) {
            return [
                'precision_tier' => $tier->value,
                'summary' => [
                    'lgas' => 0,
                    'wards' => 0,
                    'polling_units' => 0,
                ],
                'lgas' => [],
                'wards' => [],
                'polling_units' => [],
            ];
        }

        $wardQuery = \Illuminate\Support\Facades\DB::table('wards as w')
            ->join('local_government_areas as l', 'l.id', '=', 'w.lga_id')
            ->whereNull('w.deleted_at')
            ->whereIn('w.lga_id', $allowedLgaIds)
            ->orderBy('l.name')
            ->orderBy('w.name');

        if ($user->hasRole('ward_coordinator')) {
            $user->assigned_ward_id
                ? $wardQuery->where('w.id', $user->assigned_ward_id)
                : $wardQuery->whereRaw('1 = 0');
        }

        if (! empty($filters['ward_id'])) {
            $wardQuery->where('w.id', (int) $filters['ward_id']);
        }

        $wardRows = $wardQuery->get([
            'w.id',
            'w.lga_id',
            'l.name as lga_name',
            'w.code',
            'w.name',
            'w.center_lat',
            'w.center_lng',
            'w.verification_status',
        ]);

        $allowedWardIds = $wardRows->pluck('id')->all();
        $includeWards = in_array($tier, [GeoCoordinateTier::EXACT, GeoCoordinateTier::WARD_CENTROID], true);
        $includePus = $tier === GeoCoordinateTier::EXACT;

        $puQuery = \Illuminate\Support\Facades\DB::table('polling_units as p')
            ->join('wards as w', 'w.id', '=', 'p.ward_id')
            ->join('local_government_areas as l', 'l.id', '=', 'w.lga_id')
            ->whereNull('p.deleted_at')
            ->where('p.is_active', true);

        if ($allowedWardIds === []) {
            $puQuery->whereRaw('1 = 0');
        } else {
            $puQuery->whereIn('p.ward_id', $allowedWardIds);
        }

        $puCount = (clone $puQuery)->count();

        $pollingUnits = [];
        if ($includePus && $puCount > 0) {
            $puRows = $puQuery->orderBy('p.id')->get([
                'p.id',
                'p.ward_id',
                'w.lga_id',
                'w.name as ward_name',
                'l.name as lga_name',
                'p.code',
                'p.name',
                'p.latitude',
                'p.longitude',
                'p.verification_status',
            ]);

            foreach ($puRows as $pu) {
                if ($pu->latitude === null || $pu->longitude === null) {
                    continue;
                }

                $pollingUnits[] = [
                    'id' => (int) $pu->id,
                    'ward_id' => (int) $pu->ward_id,
                    'lga_id' => (int) $pu->lga_id,
                    'code' => $pu->code,
                    'name' => $pu->name,
                    'ward_name' => $pu->ward_name,
                    'lga_name' => $pu->lga_name,
                    'lat' => (float) $pu->latitude,
                    'lng' => (float) $pu->longitude,
                    'status' => $pu->verification_status,
                ];
            }
        }

        $wards = [];
        if ($includeWards) {
            foreach ($wardRows as $ward) {
                $wards[] = [
                    'id' => (int) $ward->id,
                    'lga_id' => (int) $ward->lga_id,
                    'lga_name' => $ward->lga_name,
                    'code' => $ward->code,
                    'name' => $ward->name,
                    'lat' => $ward->center_lat !== null ? (float) $ward->center_lat : null,
                    'lng' => $ward->center_lng !== null ? (float) $ward->center_lng : null,
                    'status' => $ward->verification_status,
                ];
            }
        }

        return [
            'precision_tier' => $tier->value,
            'summary' => [
                'lgas' => $lgas->count(),
                'wards' => $wardRows->count(),
                'polling_units' => $puCount,
            ],
            'lgas' => $lgas->map(fn ($lga): array => [
                'id' => (int) $lga->id,
                'code' => $lga->code,
                'name' => $lga->name,
                'lat' => $lga->center_lat !== null ? (float) $lga->center_lat : null,
                'lng' => $lga->center_lng !== null ? (float) $lga->center_lng : null,
            ])->values()->all(),
            'wards' => $wards,
            'polling_units' => $pollingUnits,
        ];
    }
}
