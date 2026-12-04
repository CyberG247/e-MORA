<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OperationalAnnouncementResource\Pages;
use App\Models\OperationalAnnouncement;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class OperationalAnnouncementResource extends Resource
{
    protected static ?string $model = OperationalAnnouncement::class;

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Announcements';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('notifications.view');
    }

    public static function canCreate(): bool
    {
        $u = auth()->user();

        return (bool) ($u && ! $u->hasRole('auditor') && $u->can('announcements.manage'));
    }

    public static function canEdit($record): bool
    {
        return self::canCreate();
    }

    public static function canDelete($record): bool
    {
        return self::canCreate();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('title')->required()->maxLength(200),
            Forms\Components\Select::make('severity')->options([
                'info' => 'Info',
                'advisory' => 'Advisory',
                'urgent' => 'Urgent',
                'maintenance' => 'Maintenance',
            ])->required(),
            Forms\Components\Textarea::make('body')->required()->columnSpanFull(),
            Forms\Components\DateTimePicker::make('published_at')->default(now()),
            Forms\Components\DateTimePicker::make('expires_at'),
            Forms\Components\Hidden::make('published_by_user_id')->default(fn () => auth()->id()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')->searchable(),
                Tables\Columns\TextColumn::make('severity')->badge(),
                Tables\Columns\TextColumn::make('published_at')->dateTime()->sortable(),
                Tables\Columns\TextColumn::make('expires_at')->dateTime(),
            ])
            ->defaultSort('id', 'desc')
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOperationalAnnouncements::route('/'),
            'create' => Pages\CreateOperationalAnnouncement::route('/create'),
            'edit' => Pages\EditOperationalAnnouncement::route('/{record}/edit'),
        ];
    }
}
