<?php

namespace App\Filament\Resources;

use App\Domains\Audit\AuditService;
use App\Domains\Compliance\Enums\AccountStatus;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = 'Security & Audit';

    protected static ?string $navigationLabel = 'Users & Roles';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(150),
            Forms\Components\TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('phone')->maxLength(30),
            Forms\Components\TextInput::make('password')
                ->password()
                ->dehydrated(fn (?string $state) => filled($state))
                ->required(fn (string $operation) => $operation === 'create')
                ->minLength(12),
            Forms\Components\Select::make('roles')
                ->relationship('roles', 'name')
                ->multiple()
                ->preload()
                ->required(),
            Forms\Components\Select::make('account_status')
                ->options(collect(AccountStatus::cases())->mapWithKeys(fn ($s) => [$s->value => strtoupper($s->value)]))
                ->required(),
            Forms\Components\Select::make('assigned_state_id')->relationship('assignedState', 'name'),
            Forms\Components\Select::make('assigned_lga_id')->relationship('assignedLga', 'name'),
            Forms\Components\Select::make('assigned_ward_id')->relationship('assignedWard', 'name'),
            Forms\Components\DateTimePicker::make('expires_at')->label('Temporary Access Expiry'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('roles.name')->label('Roles')->badge(),
                Tables\Columns\TextColumn::make('assignedLga.name')->label('LGA Scope'),
                Tables\Columns\TextColumn::make('account_status')
                    ->badge()
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'active' => 'success',
                        'suspended', 'expired' => 'danger',
                        default => 'warning',
                    }),
                Tables\Columns\IconColumn::make('mfa_confirmed_at')
                    ->label('MFA')
                    ->boolean()
                    ->getStateUsing(fn (User $record) => $record->hasMfaEnabled()),
                Tables\Columns\TextColumn::make('last_login_at')->dateTime()->sortable(),
            ])
            ->actions([
                Tables\Actions\Action::make('approveUser')
                    ->label('Approve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (User $record) => $record->account_status !== AccountStatus::ACTIVE && auth()->user()?->can('approve', $record))
                    ->action(function (User $record, AuditService $audit): void {
                        $record->update([
                            'account_status' => AccountStatus::ACTIVE,
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                        ]);
                        $audit->record('user.approved', auth()->user(), $record);
                        Notification::make()->title('User approved')->success()->send();
                    }),
                Tables\Actions\Action::make('suspendUser')
                    ->label('Suspend')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn (User $record) => $record->account_status === AccountStatus::ACTIVE
                        && $record->id !== auth()->id()
                        && ! auth()->user()?->hasRole('auditor')
                        && auth()->user()?->can('users.suspend'))
                    ->action(function (User $record, AuditService $audit): void {
                        $record->update(['account_status' => AccountStatus::SUSPENDED]);
                        $record->tokens()->delete();
                        $audit->record('user.suspended', auth()->user(), $record);
                        Notification::make()->title('User suspended & tokens revoked')->warning()->send();
                    }),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
