<?php

namespace App\Filament\Widgets;

use App\Domains\Reporting\DashboardMetricsService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EmoraStatsOverviewWidget extends BaseWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        $summary = app(DashboardMetricsService::class)->summary($user, [
            'state_id' => $this->filters['state_id'] ?? null,
            'lga_id' => $this->filters['lga_id'] ?? null,
            'ward_id' => $this->filters['ward_id'] ?? null,
        ]);

        return [
            Stat::make('Registered Observers', (string) $summary['observers']['total'])
                ->description("{$summary['observers']['active']} active • {$summary['observers']['inactive']} inactive")
                ->color('primary'),
            Stat::make('Geographic Coverage', "{$summary['geography']['coverage_percent']}%")
                ->description("{$summary['geography']['covered_wards']}/{$summary['geography']['participating_wards']} wards • {$summary['geography']['participating_lgas']} LGAs")
                ->color('success'),
            Stat::make('Reports Received', (string) $summary['observations']['received'])
                ->description("{$summary['observations']['awaiting_review']} awaiting review • {$summary['observations']['verified']} verified")
                ->color('info'),
            Stat::make('Open Incidents', (string) $summary['incidents']['open'])
                ->description("{$summary['incidents']['critical']} critical • {$summary['incidents']['resolved']} resolved")
                ->color($summary['incidents']['critical'] > 0 ? 'danger' : 'warning'),
            Stat::make('Evidence Submitted', (string) $summary['evidence_submitted'])
                ->description('SHA-256 verified internal custody')
                ->color('primary'),
            Stat::make('System Health', strtoupper($summary['system_health']))
                ->description('Internal Party Observation (Non-Official)')
                ->color('success'),
        ];
    }
}
