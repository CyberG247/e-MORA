<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PollingUnitResource\Pages;
use App\Models\PollingUnit;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PollingUnitResource extends Resource
{
    protected static ?string $model = PollingUnit::class;

    protected static ?string $navigationIcon = 'heroicon-o-flag';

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

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();
        if ($user?->assigned_ward_id) {
            $query->where('ward_id', $user->assigned_ward_id);
        } elseif ($user?->assigned_lga_id) {
            $query->whereHas('ward', fn ($q) => $q->where('lga_id', $user->assigned_lga_id));
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('ward_id')->relationship('ward', 'name')->searchable()->required(),
            Forms\Components\TextInput::make('code')->required()->maxLength(40),
            Forms\Components\TextInput::make('name')->required()->maxLength(200),
            Forms\Components\TextInput::make('latitude')->numeric(),
            Forms\Components\TextInput::make('longitude')->numeric(),
            Forms\Components\TextInput::make('data_source')->required()->maxLength(190),
            Forms\Components\TextInput::make('source_reference')->maxLength(255),
            Forms\Components\Select::make('verification_status')->options([
                'unverified' => 'Unverified',
                'source_verified' => 'Source Verified',
                'disputed' => 'Disputed',
            ])->required(),
            Forms\Components\Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ward.lga.name')->label('LGA')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('ward.name')->label('Ward')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('code')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('name')->searchable()->limit(35),
                Tables\Columns\TextColumn::make('verification_status')->badge(),
                Tables\Columns\TextColumn::make('data_source')->limit(30),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPollingUnits::route('/'),
            'create' => Pages\CreatePollingUnit::route('/create'),
            'edit' => Pages\EditPollingUnit::route('/{record}/edit'),
        ];
    }
}
