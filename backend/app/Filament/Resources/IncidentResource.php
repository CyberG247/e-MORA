<?php

namespace App\Filament\Resources;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Incidents\IncidentService;
use App\Filament\Resources\IncidentResource\Pages;
use App\Models\Incident;
use App\Models\User;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class IncidentResource extends Resource
{
    protected static ?string $model = Incident::class;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationGroup = 'Command & Monitoring';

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

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['category', 'lga', 'ward', 'reporter']);
        $user = auth()->user();

        return $user ? $query->forUser($user) : $query;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Incident Record (Internal Non-Official Observation)')
                ->schema([
                    Infolists\Components\TextEntry::make('reference_code')->label('Reference'),
                    Infolists\Components\TextEntry::make('category.name')->label('Category'),
                    Infolists\Components\TextEntry::make('lga.name')->label('LGA'),
                    Infolists\Components\TextEntry::make('ward.name')->label('Ward'),
                    Infolists\Components\TextEntry::make('severity')->badge(),
                    Infolists\Components\TextEntry::make('lifecycle_status')->badge(),
                    Infolists\Components\TextEntry::make('verification_status')->badge(),
                    Infolists\Components\TextEntry::make('sla_due_at')->dateTime(),
                    Infolists\Components\TextEntry::make('original_reported_at')->label('Original Reported At (Immutable)'),
                    Infolists\Components\TextEntry::make('description')->label('Original Description (Immutable)')->columnSpanFull(),
                    Infolists\Components\TextEntry::make('resolution_notes')->columnSpanFull(),
                ])->columns(3),
            Infolists\Components\Section::make('Status History')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('statusHistories')
                        ->schema([
                            Infolists\Components\TextEntry::make('to_lifecycle_status')->label('Lifecycle'),
                            Infolists\Components\TextEntry::make('to_verification_status')->label('Verification'),
                            Infolists\Components\TextEntry::make('reason'),
                            Infolists\Components\TextEntry::make('created_at')->dateTime(),
                        ])->columns(4),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('reference_code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('title')->limit(40)->searchable(),
                Tables\Columns\TextColumn::make('lga.name')->label('LGA')->sortable(),
                Tables\Columns\TextColumn::make('severity')
                    ->badge()
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'critical' => 'danger',
                        'high' => 'warning',
                        'medium' => 'info',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('lifecycle_status')->badge(),
                Tables\Columns\TextColumn::make('verification_status')->badge(),
                Tables\Columns\TextColumn::make('sla_due_at')->dateTime()->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('lga_id')->relationship('lga', 'name')->label('LGA'),
                Tables\Filters\SelectFilter::make('severity')->options([
                    'low' => 'Low',
                    'medium' => 'Medium',
                    'high' => 'High',
                    'critical' => 'Critical',
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('assignOfficer')
                    ->label('Assign')
                    ->icon('heroicon-o-user-plus')
                    ->visible(fn (Incident $record) => (bool) auth()->user()?->can('assign', $record))
                    ->form([
                        Forms\Components\Select::make('assigned_to_user_id')
                            ->label('Response Officer')
                            ->options(fn () => User::role('incident_response_officer')->pluck('name', 'id'))
                            ->required(),
                        Forms\Components\Textarea::make('notes'),
                    ])
                    ->action(function (Incident $record, array $data, IncidentService $service): void {
                        $assignee = User::query()->findOrFail($data['assigned_to_user_id']);
                        $service->assign($record, $assignee, auth()->user(), $data['notes'] ?? null);
                        Notification::make()->title('Officer assigned')->success()->send();
                    }),
                Tables\Actions\Action::make('transition')
                    ->label('Transition')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (Incident $record) => (bool) auth()->user()?->can('transition', $record))
                    ->form([
                        Forms\Components\Select::make('lifecycle_status')
                            ->options(collect(IncidentLifecycleStatus::cases())->mapWithKeys(fn ($s) => [$s->value => strtoupper($s->value)])),
                        Forms\Components\Select::make('verification_status')
                            ->options(collect(VerificationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
                        Forms\Components\Textarea::make('reason')->required()->minLength(5),
                        Forms\Components\Textarea::make('resolution_notes'),
                    ])
                    ->action(function (Incident $record, array $data, IncidentService $service): void {
                        try {
                            $service->transition(
                                $record,
                                auth()->user(),
                                ! empty($data['lifecycle_status']) ? IncidentLifecycleStatus::from($data['lifecycle_status']) : null,
                                ! empty($data['verification_status']) ? VerificationStatus::from($data['verification_status']) : null,
                                $data['reason'],
                                $data['resolution_notes'] ?? null
                            );
                            Notification::make()->title('Incident transitioned')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Transition denied')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('addNote')
                    ->label('Note')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->visible(fn (Incident $record) => (bool) auth()->user()?->can('comment', $record))
                    ->form([
                        Forms\Components\Textarea::make('body')->required()->minLength(2),
                    ])
                    ->action(function (Incident $record, array $data, IncidentService $service): void {
                        $service->addComment($record, auth()->user(), $data['body']);
                        Notification::make()->title('Internal note logged')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIncidents::route('/'),
            'view' => Pages\ViewIncident::route('/{record}'),
        ];
    }
}
