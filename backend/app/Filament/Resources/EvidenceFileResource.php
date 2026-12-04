<?php

namespace App\Filament\Resources;

use App\Domains\Evidence\EvidenceService;
use App\Filament\Resources\EvidenceFileResource\Pages;
use App\Models\EvidenceFile;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class EvidenceFileResource extends Resource
{
    protected static ?string $model = EvidenceFile::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Evidence & Results';

    protected static ?string $navigationLabel = 'Evidence Custody';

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
        $query = parent::getEloquentQuery()->with(['uploader', 'lga', 'custodyRecords']);
        $user = auth()->user();

        return $user ? $query->forUser($user) : $query;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Evidence Metadata & Hash Custody')
                ->description('SHA-256 hash verifies file bit-integrity since ingest; it does not prove content truthfulness.')
                ->schema([
                    Infolists\Components\TextEntry::make('original_filename'),
                    Infolists\Components\TextEntry::make('detected_magic_mime')->label('Verified MIME'),
                    Infolists\Components\TextEntry::make('scan_status')->badge(),
                    Infolists\Components\TextEntry::make('sha256_hash')->label('SHA-256')->copyable()->columnSpanFull(),
                    Infolists\Components\TextEntry::make('uploaded_at')->dateTime(),
                ])->columns(3),
            Infolists\Components\Section::make('Chain of Custody Records')
                ->schema([
                    Infolists\Components\RepeatableEntry::make('custodyRecords')
                        ->schema([
                            Infolists\Components\TextEntry::make('custody_event'),
                            Infolists\Components\TextEntry::make('storage_location'),
                            Infolists\Components\TextEntry::make('notes'),
                            Infolists\Components\TextEntry::make('created_at')->dateTime(),
                        ])->columns(4),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('original_filename')->searchable(),
                Tables\Columns\TextColumn::make('detected_magic_mime')->label('MIME'),
                Tables\Columns\TextColumn::make('lga.name')->label('LGA'),
                Tables\Columns\TextColumn::make('scan_status')->badge()->color('success'),
                Tables\Columns\TextColumn::make('sha256_hash')->limit(16)->tooltip(fn ($record) => $record->sha256_hash),
                Tables\Columns\TextColumn::make('uploaded_at')->dateTime()->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('downloadOriginal')
                    ->label('Download Original')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (EvidenceFile $record) => (bool) auth()->user()?->can('downloadOriginal', $record))
                    ->action(function (EvidenceFile $record, EvidenceService $service) {
                        $dl = $service->prepareOriginalDownload($record, auth()->user(), 'Filament Control Room Review');

                        return Storage::disk($dl['disk'])->download($dl['path'], $dl['filename'], [
                            'Content-Type' => $dl['mime'],
                            'X-Evidence-SHA256' => $record->sha256_hash,
                        ]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEvidenceFiles::route('/'),
            'view' => Pages\ViewEvidenceFile::route('/{record}'),
        ];
    }
}
