<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AuditIntegrityWidget;
use App\Filament\Widgets\EmoraStatsOverviewWidget;
use App\Filament\Widgets\IncidentDistributionChartWidget;
use App\Filament\Widgets\LgaCoverageChartWidget;
use App\Filament\Widgets\RecentOperationalActivityWidget;
use App\Models\LocalGovernmentArea;
use App\Models\State;
use App\Models\Ward;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    public function getTitle(): string|Htmlable
    {
        $user = auth()->user();

        if (! $user) {
            return 'E-Mora Control Room';
        }

        return match (true) {
            $user->hasRole('super_admin') => 'Super Administrator Command',
            $user->hasRole('state_director') => 'State Operations Director Command',
            $user->hasRole('control_room_manager') => 'Control Room Manager Command',
            $user->hasRole('lga_coordinator') => 'LGA Coordinator Command',
            $user->hasRole('incident_response_officer') => 'Incident Response Command',
            $user->hasRole('auditor') => 'Auditor Compliance Command',
            $user->hasRole('cybersecurity_admin') => 'Cybersecurity Operations Command',
            $user->hasRole('evidence_officer') => 'Evidence & Documentation Command',
            $user->hasRole('legal_compliance_officer') => 'Legal & Compliance Command',
            $user->hasRole('management_viewer') => 'Executive Read-Only Overview',
            default => 'E-Mora Control Room',
        };
    }

    public function getSubheading(): ?string
    {
        return config('emora.tagline').' • '.config('emora.disclaimer');
    }

    public function filtersForm(Form $form): Form
    {
        $user = auth()->user();

        return $form->schema([
            Select::make('state_id')
                ->label('State')
                ->options(fn () => State::query()->orderBy('name')->pluck('name', 'id'))
                ->default($user?->assigned_state_id)
                ->disabled(fn () => $user && ! $user->hasAnyRole(['super_admin', 'cybersecurity_admin', 'auditor'])),
            Select::make('lga_id')
                ->label('Local Government Area (LGA)')
                ->options(function () use ($user) {
                    $q = LocalGovernmentArea::query()->orderBy('name');
                    if ($user?->assigned_lga_id) {
                        $q->where('id', $user->assigned_lga_id);
                    }

                    return $q->pluck('name', 'id');
                })
                ->default($user?->assigned_lga_id)
                ->disabled(fn () => (bool) $user?->assigned_lga_id)
                ->searchable(),
            Select::make('ward_id')
                ->label('Ward')
                ->options(function (callable $get) use ($user) {
                    $q = Ward::query()->orderBy('name');
                    $lgaId = $get('lga_id') ?: $user?->assigned_lga_id;
                    if ($lgaId) {
                        $q->where('lga_id', $lgaId);
                    }

                    return $q->pluck('name', 'id');
                })
                ->searchable(),
        ])->columns(3);
    }

    public function getWidgets(): array
    {
        $user = auth()->user();
        $widgets = [
            EmoraStatsOverviewWidget::class,
        ];

        if ($user && $user->hasAnyRole(['super_admin', 'cybersecurity_admin', 'auditor'])) {
            $widgets[] = AuditIntegrityWidget::class;
        }

        if ($user && ! $user->hasRole('cybersecurity_admin')) {
            $widgets[] = IncidentDistributionChartWidget::class;
            $widgets[] = LgaCoverageChartWidget::class;
            $widgets[] = RecentOperationalActivityWidget::class;
        }

        return $widgets;
    }
}
