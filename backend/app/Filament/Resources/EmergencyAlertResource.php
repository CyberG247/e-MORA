<?php

namespace App\Filament\Resources;

use App\Domains\Incidents\EmergencyAlertService;
use App\Filament\Resources\EmergencyAlertResource\Pages;
use App\Models\EmergencyAlert;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EmergencyAlertResource extends Resource
{
    protected static ?string $model = EmergencyAlert::class;

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationGroup = 'Command & Monitoring';

    protected static ?string $navigationLabel = 'Emergency SOS Alerts';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('incidents.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        if (! $user || ! $user->can('incidents.view')) {
            return null;
        }

        $count = EmergencyAlert::query()
            ->forUser($user)
            ->where('status', 'active')
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'incident',
            'lga',
            'ward',
            'pollingUnit',
            'reporter',
            'observerProfile',
            'acknowledgedBy',
        ]);

        $user = auth()->user();

        return $user ? $query->forUser($user) : $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('incident.reference_code')
                    ->label('Reference')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('emergency_type')
                    ->label('Emergency Type')
                    ->formatStateUsing(fn (string $state) => EmergencyAlert::TYPES[$state] ?? $state)
                    ->badge()
                    ->color('danger'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'danger',
                        'acknowledged' => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('lga.name')->label('LGA')->sortable(),
                Tables\Columns\TextColumn::make('ward.name')->label('Ward')->placeholder('-'),
                Tables\Columns\TextColumn::make('pollingUnit.name')->label('Polling Unit')->limit(28)->placeholder('-'),
                Tables\Columns\TextColumn::make('reporter.name')->label('Polling Agent / Reporter')->searchable(),
                Tables\Columns\TextColumn::make('observerProfile.observer_code')->label('Observer ID')->placeholder('-'),
                Tables\Columns\TextColumn::make('triggered_at')->dateTime()->sortable(),
                Tables\Columns\TextColumn::make('acknowledgedBy.name')->label('Acknowledged By')->placeholder('-'),
            ])
            ->defaultSort('triggered_at', 'desc')
            ->actions([
                Tables\Actions\Action::make('acknowledge')
                    ->label('Acknowledge & Silence')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(function (EmergencyAlert $record): bool {
                        $user = auth()->user();

                        return $record->status === 'active'
                            && $user !== null
                            && ! $user->hasRole('auditor')
                            && ($user->can('incidents.update') || $user->can('incidents.review') || $user->can('incidents.assign'));
                    })
                    ->form([
                        Forms\Components\Textarea::make('notes')
                            ->label('Control Room Acknowledgment Notes')
                            ->placeholder('e.g., Contacted LGA coordinator and security liaison.')
                            ->maxLength(1000),
                    ])
                    ->action(function (EmergencyAlert $record, array $data, EmergencyAlertService $service): void {
                        try {
                            $service->acknowledge($record, auth()->user(), $data['notes'] ?? null);
                            Notification::make()->title('Emergency SOS acknowledged & alarm silenced')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Action denied')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('openIncident')
                    ->label('Open Incident')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (EmergencyAlert $record): string => IncidentResource::getUrl('view', ['record' => $record->incident_id])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmergencyAlerts::route('/'),
        ];
    }
}
