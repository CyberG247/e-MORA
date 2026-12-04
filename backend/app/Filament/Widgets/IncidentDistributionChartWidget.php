<?php

namespace App\Filament\Widgets;

use App\Domains\Compliance\Enums\SeverityLevel;
use App\Models\Incident;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class IncidentDistributionChartWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?string $heading = 'Incidents by Severity (Internal Observation)';

    protected static ?int $sort = 3;

    protected function getData(): array
    {
        $user = auth()->user();
        $base = Incident::query();
        if ($user) {
            $base->forUser($user);
        }
        if (! empty($this->filters['lga_id'])) {
            $base->where('lga_id', (int) $this->filters['lga_id']);
        }

        $counts = [];
        foreach (SeverityLevel::cases() as $sev) {
            $counts[] = (clone $base)->where('severity', $sev->value)->count();
        }

        return [
            'datasets' => [
                [
                    'label' => 'Incidents',
                    'data' => $counts,
                    'backgroundColor' => ['#008751', '#047857', '#B4821E', '#DC2626'],
                ],
            ],
            'labels' => ['Low', 'Medium', 'High', 'Critical'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
