<?php

namespace App\Filament\Pages;

use App\Domains\Geography\GeographicScopeService;
use App\Domains\Geography\GisService;
use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use App\Models\Ward;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class GisOperationalMap extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationGroup = 'Reporting & GIS';

    protected static ?string $navigationLabel = 'GIS Operational Map';

    protected static ?string $title = 'GIS Operational Situational Map';

    protected static string $view = 'filament.pages.gis-operational-map';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('gis.view');
    }

    public function getPrecisionTier(): string
    {
        $user = auth()->user();

        return $user ? app(GeographicScopeService::class)->coordinateTierFor($user)->value : 'none';
    }

    /**
     * @return array{lgas:int, wards:int, polling_units:int}
     */
    public function getGeographySummary(): array
    {
        $user = auth()->user();

        return $user
            ? app(GisService::class)->geographyMapData($user)['summary']
            : ['lgas' => 0, 'wards' => 0, 'polling_units' => 0];
    }

    public function getLgas(): Collection
    {
        $user = auth()->user();
        $q = LocalGovernmentArea::query()->orderBy('name');
        if ($user?->assigned_lga_id) {
            $q->where('id', $user->assigned_lga_id);
        }

        return $q->get(['id', 'name']);
    }

    public function getCoverageGapWards(): Collection
    {
        $user = auth()->user();
        $reportedWardIds = Observation::query()
            ->when($user, fn ($q) => $q->forUser($user))
            ->whereNotNull('ward_id')
            ->distinct()
            ->pluck('ward_id');

        return Ward::query()
            ->with('lga:id,name')
            ->when($user?->assigned_lga_id, fn ($q) => $q->where('lga_id', $user->assigned_lga_id))
            ->whereNotIn('id', $reportedWardIds)
            ->orderBy('lga_id')
            ->orderBy('name')
            ->limit(25)
            ->get();
    }
}
