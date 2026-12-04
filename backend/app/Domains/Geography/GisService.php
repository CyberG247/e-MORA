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
            ->with(['lga:id,name,center_lat,center_lng', 'ward:id,name,center_lat,center_lng', 'category:id,name'])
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
                $lat = $incident->latitude ?? $incident->ward?->center_lat ?? $incident->lga?->center_lat;
                $lng = $incident->longitude ?? $incident->ward?->center_lng ?? $incident->lga?->center_lng;
            } else {
                // WARD_CENTROID tier explicitly redacts exact observer/incident GPS coordinates.
                $lat = $incident->ward?->center_lat ?? $incident->lga?->center_lat;
                $lng = $incident->ward?->center_lng ?? $incident->lga?->center_lng;
            }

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
}
