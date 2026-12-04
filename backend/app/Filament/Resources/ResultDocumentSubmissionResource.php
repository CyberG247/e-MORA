<?php

namespace App\Filament\Resources;

use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\ResultsReview\ResultReviewService;
use App\Filament\Resources\ResultDocumentSubmissionResource\Pages;
use App\Models\ResultDocumentSubmission;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ResultDocumentSubmissionResource extends Resource
{
    protected static ?string $model = ResultDocumentSubmission::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static ?string $navigationGroup = 'Evidence & Results';

    protected static ?string $navigationLabel = 'Result Document Review';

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
        $query = parent::getEloquentQuery()->with(['lga', 'ward', 'pollingUnit', 'entries']);
        $user = auth()->user();

        return $user ? $query->forUser($user) : $query;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Non-Official Observer Result Transcription')
                ->description('Transcribed figures are internal party observations only — never certified INEC results.')
                ->schema([
                    Infolists\Components\TextEntry::make('stated_location_text'),
                    Infolists\Components\TextEntry::make('stated_source'),
                    Infolists\Components\TextEntry::make('verification_status')->badge(),
                    Infolists\Components\IconEntry::make('discrepancy_flagged')->boolean()->label('Discrepancy Flagged'),
                    Infolists\Components\TextEntry::make('discrepancy_summary')->columnSpanFull(),
                ])->columns(2),
            Infolists\Components\Section::make('Transcribed Figures')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('entries')
                        ->schema([
                            Infolists\Components\TextEntry::make('entry_key'),
                            Infolists\Components\TextEntry::make('entry_label'),
                            Infolists\Components\TextEntry::make('recorded_value_raw')->label('Transcribed Value'),
                        ])->columns(3),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('lga.name')->label('LGA')->sortable(),
                Tables\Columns\TextColumn::make('ward.name')->label('Ward'),
                Tables\Columns\TextColumn::make('stated_source')->searchable(),
                Tables\Columns\IconColumn::make('discrepancy_flagged')->boolean()->label('Discrepancy'),
                Tables\Columns\TextColumn::make('verification_status')->badge(),
                Tables\Columns\TextColumn::make('received_at')->dateTime()->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('review')
                    ->label('Human Review')
                    ->icon('heroicon-o-check-circle')
                    ->visible(fn (ResultDocumentSubmission $record) => (bool) auth()->user()?->can('review', $record))
                    ->form([
                        Forms\Components\Select::make('verification_status')
                            ->options(collect(VerificationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                            ->required(),
                        Forms\Components\Select::make('decision')
                            ->options([
                                'comment' => 'Comment',
                                'flag_discrepancy' => 'Flag Discrepancy',
                                'corroborate' => 'Corroborate',
                                'verify' => 'Verify',
                                'close' => 'Close',
                            ])->required(),
                        Forms\Components\Textarea::make('rationale')->required()->minLength(5),
                    ])
                    ->action(function (ResultDocumentSubmission $record, array $data, ResultReviewService $service): void {
                        try {
                            $service->review(
                                $record,
                                auth()->user(),
                                VerificationStatus::from($data['verification_status']),
                                $data['decision'],
                                $data['rationale']
                            );
                            Notification::make()->title('Document review saved')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Review rejected')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListResultDocumentSubmissions::route('/'),
            'view' => Pages\ViewResultDocumentSubmission::route('/{record}'),
        ];
    }
}
