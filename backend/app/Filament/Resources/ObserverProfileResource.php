<?php

namespace App\Filament\Resources;

use App\Domains\Audit\AuditService;
use App\Domains\Compliance\Enums\AccountStatus;
use App\Filament\Resources\ObserverProfileResource\Pages;
use App\Models\ObserverAssignment;
use App\Models\ObserverProfile;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ObserverProfileResource extends Resource
{
    protected static ?string $model = ObserverProfile::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Observers';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['user', 'state', 'lga', 'ward', 'pollingUnit']);
        $user = auth()->user();

        return $user ? $query->forUser($user) : $query;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('user_id')->relationship('user', 'name')->searchable()->required(),
            Forms\Components\TextInput::make('observer_code')->required()->maxLength(40),
            Forms\Components\Select::make('state_id')->relationship('state', 'name')->required(),
            Forms\Components\Select::make('lga_id')->relationship('lga', 'name')->required(),
            Forms\Components\Select::make('ward_id')->relationship('ward', 'name'),
            Forms\Components\Select::make('polling_unit_id')->relationship('pollingUnit', 'name'),
            Forms\Components\Select::make('training_status')->options([
                'not_started' => 'Not Started',
                'in_progress' => 'In Progress',
                'completed' => 'Completed',
                'expired' => 'Expired',
            ])->required(),
            Forms\Components\Select::make('operational_status')->options([
                'pending' => 'Pending',
                'active' => 'Active',
                'inactive' => 'Inactive',
                'suspended' => 'Suspended',
                'reassigned' => 'Reassigned',
            ])->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('observer_code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('user.name')->label('Observer')->searchable(),
                Tables\Columns\TextColumn::make('lga.name')->label('LGA')->sortable(),
                Tables\Columns\TextColumn::make('ward.name')->label('Ward'),
                Tables\Columns\TextColumn::make('training_status')->badge(),
                Tables\Columns\TextColumn::make('operational_status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'active' => 'success',
                        'suspended' => 'danger',
                        'pending' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('lga_id')->relationship('lga', 'name')->label('LGA'),
                Tables\Filters\SelectFilter::make('operational_status')->options([
                    'pending' => 'Pending',
                    'active' => 'Active',
                    'inactive' => 'Inactive',
                    'suspended' => 'Suspended',
                ]),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (ObserverProfile $record) => $record->operational_status !== 'active' && auth()->user()?->can('approve', $record))
                    ->action(function (ObserverProfile $record, AuditService $audit): void {
                        DB::transaction(function () use ($record, $audit): void {
                            $record->update([
                                'operational_status' => 'active',
                                'approved_by' => auth()->id(),
                                'approved_at' => now(),
                            ]);
                            $record->user()->update([
                                'account_status' => AccountStatus::ACTIVE,
                                'approved_by' => auth()->id(),
                                'approved_at' => now(),
                            ]);
                            $audit->record('observer.approved', auth()->user(), $record);
                        });

                        Notification::make()->title('Observer approved')->success()->send();
                    }),
                Tables\Actions\Action::make('reassign')
                    ->label('Reassign')
                    ->icon('heroicon-o-arrows-right-left')
                    ->visible(fn (ObserverProfile $record) => (bool) auth()->user()?->can('update', $record))
                    ->form([
                        Forms\Components\Select::make('lga_id')->relationship('lga', 'name')->required(),
                        Forms\Components\Select::make('ward_id')->relationship('ward', 'name'),
                        Forms\Components\Textarea::make('notes'),
                    ])
                    ->action(function (ObserverProfile $record, array $data, AuditService $audit): void {
                        DB::transaction(function () use ($record, $data, $audit): void {
                            ObserverAssignment::query()->where('observer_profile_id', $record->id)->where('is_current', true)->update(['is_current' => false, 'effective_to' => now()]);
                            ObserverAssignment::query()->create([
                                'observer_profile_id' => $record->id,
                                'state_id' => $record->state_id,
                                'lga_id' => $data['lga_id'],
                                'ward_id' => $data['ward_id'] ?? null,
                                'assigned_by' => auth()->id(),
                                'effective_from' => now(),
                                'is_current' => true,
                                'notes' => $data['notes'] ?? null,
                            ]);
                            $record->update(['lga_id' => $data['lga_id'], 'ward_id' => $data['ward_id'] ?? null]);
                            $record->user()->update(['assigned_lga_id' => $data['lga_id'], 'assigned_ward_id' => $data['ward_id'] ?? null]);
                            $audit->record('observer.reassigned', auth()->user(), $record, null, $data);
                        });

                        Notification::make()->title('Observer reassigned')->success()->send();
                    }),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListObserverProfiles::route('/'),
            'create' => Pages\CreateObserverProfile::route('/create'),
            'edit' => Pages\EditObserverProfile::route('/{record}/edit'),
        ];
    }
}
