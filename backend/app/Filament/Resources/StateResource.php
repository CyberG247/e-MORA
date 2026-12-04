<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StateResource\Pages;
use App\Models\State;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class StateResource extends Resource
{
    protected static ?string $model = State::class;

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationGroup = 'Geography';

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

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')->required()->maxLength(16),
            Forms\Components\TextInput::make('name')->required()->maxLength(120),
            Forms\Components\Toggle::make('is_active')->default(true),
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
                Tables\Columns\TextColumn::make('code')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('name')->sortable()->searchable(),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
                Tables\Columns\TextColumn::make('verification_status')->badge(),
                Tables\Columns\TextColumn::make('data_source')->limit(40),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStates::route('/'),
            'create' => Pages\CreateState::route('/create'),
            'edit' => Pages\EditState::route('/{record}/edit'),
        ];
    }
}
