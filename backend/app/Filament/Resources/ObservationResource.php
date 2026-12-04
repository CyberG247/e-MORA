<?php

namespace App\Filament\Resources;

use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Observations\ObservationService;
use App\Filament\Resources\ObservationResource\Pages;
use App\Models\Observation;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ObservationResource extends Resource
{
    protected static ?string $model = Observation::class;

    protected static ?string $navigationIcon = 'heroicon-o-eye';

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
        $query = parent::getEloquentQuery()->with(['user', 'lga', 'ward']);
        $user = auth()->user();

        return $user ? $query->forUser($user) : $query;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\TextEntry::make('public_id')->label('UUID'),
            Infolists\Components\TextEntry::make('lga.name')->label('LGA'),
            Infolists\Components\TextEntry::make('ward.name')->label('Ward'),
            Infolists\Components\TextEntry::make('category'),
            Infolists\Components\TextEntry::make('urgency')->badge(),
            Infolists\Components\TextEntry::make('verification_status')->badge(),
            Infolists\Components\TextEntry::make('original_captured_at')->label('Original Captured Time (Immutable)'),
            Infolists\Components\TextEntry::make('description')->label('Original Description (Immutable)')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('category')->searchable(),
                Tables\Columns\TextColumn::make('lga.name')->label('LGA')->sortable(),
                Tables\Columns\TextColumn::make('ward.name')->label('Ward'),
                Tables\Columns\TextColumn::make('urgency')->badge(),
                Tables\Columns\TextColumn::make('verification_status')->badge(),
                Tables\Columns\TextColumn::make('original_captured_at')->dateTime()->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('review')
                    ->label('Human Review')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->visible(fn (Observation $record) => (bool) auth()->user()?->can('review', $record))
                    ->form([
                        Forms\Components\Select::make('verification_status')
                            ->options(collect(VerificationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                            ->required(),
                        Forms\Components\Select::make('decision')
                            ->options([
                                'comment' => 'Comment / Triage',
                                'corroborate' => 'Corroborate',
                                'verify' => 'Verify Finding',
                                'reject_to_unverified' => 'Mark Unverified',
                                'close' => 'Close',
                            ])->required(),
                        Forms\Components\Textarea::make('rationale')->required()->minLength(5),
                    ])
                    ->action(function (Observation $record, array $data, ObservationService $service): void {
                        try {
                            $service->review(
                                $record,
                                auth()->user(),
                                VerificationStatus::from($data['verification_status']),
                                $data['decision'],
                                $data['rationale']
                            );
                            Notification::make()->title('Review recorded')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Transition rejected')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListObservations::route('/'),
            'view' => Pages\ViewObservation::route('/{record}'),
        ];
    }
}
