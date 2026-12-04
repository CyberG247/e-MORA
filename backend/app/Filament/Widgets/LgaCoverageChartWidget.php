<?php

namespace App\Filament\Widgets;

use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use Filament\Widgets\ChartWidget;

class LgaCoverageChartWidget extends ChartWidget
{
    protected static ?string $heading = 'Reporting Activity by LGA';

    protected static ?int $sort = 4;

    protected function getData(): array
    {
        $user = auth()->user();
        $lgaQuery = LocalGovernmentArea::query()->orderBy('name');
        if ($user?->assigned_lga_id) {
            $lgaQuery->where('id', $user->assigned_lga_id);
        }
        $lgas = $lgaQuery->get();

        $obsQuery = Observation::query();
        if ($user) {
            $obsQuery->forUser($user);
        }
        $counts = $obsQuery->selectRaw('lga_id, COUNT(*) as total')->groupBy('lga_id')->pluck('total', 'lga_id');

        return [
            'datasets' => [
                [
                    'label' => 'Observations Received',
                    'data' => $lgas->map(fn ($lga) => (int) ($counts[$lga->id] ?? 0))->all(),
                    'backgroundColor' => '#008751',
                ],
            ],
            'labels' => $lgas->pluck('name')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
