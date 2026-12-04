<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LocalGovernmentAreaResource\Pages;
use App\Models\LocalGovernmentArea;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LocalGovernmentAreaResource extends Resource
{
    protected static ?string $model = LocalGovernmentArea::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Geography';

    protected static ?string $navigationLabel = 'LGAs';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('geography.view');
    }

    public static function canCreate(): bool
    {
        $u = auth()->user();

        return (bool) ($u && ! $u->hasRole('auditor') && $u->can('geography.manage'));
    }

    public static function canEdit($record): bool
    {
        return self::canCreate();
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();
        if ($user?->assigned_lga_id) {
            $query->where('id', $user->assigned_lga_id);
        } elseif ($user?->assigned_state_id && ! $user->hasAnyRole(['super_admin', 'auditor', 'cybersecurity_admin'])) {
            $query->where('state_id', $user->assigned_state_id);
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('state_id')->relationship('state', 'name')->required(),
            Forms\Components\TextInput::make('code')->required()->maxLength(32),
            Forms\Components\TextInput::make('name')->required()->maxLength(120),
            Forms\Components\TextInput::make('center_lat')->numeric(),
            Forms\Components\TextInput::make('center_lng')->numeric(),
            Forms\Components\TextInput::make('data_source')->required()->maxLength(190),
            Forms\Components\Select::make('verification_status')->options([
                'unverified' => 'Unverified',
                'source_verified' => 'Source Verified',
                'disputed' => 'Disputed',
            ])->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('state.name')->sortable(),
                Tables\Columns\TextColumn::make('code')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('name')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('wards_count')->counts('wards')->label('Wards'),
                Tables\Columns\TextColumn::make('verification_status')->badge(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLocalGovernmentAreas::route('/'),
            'create' => Pages\CreateLocalGovernmentArea::route('/create'),
            'edit' => Pages\EditLocalGovernmentArea::route('/{record}/edit'),
        ];
    }
}
