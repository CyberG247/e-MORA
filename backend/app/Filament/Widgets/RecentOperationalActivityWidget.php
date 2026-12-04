<?php

namespace App\Filament\Widgets;

use App\Models\Incident;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentOperationalActivityWidget extends BaseWidget
{
    protected static ?string $heading = 'Recent Scoped Incidents';

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $user = auth()->user();

        return $table
            ->query(
                Incident::query()
                    ->with(['lga', 'ward', 'category'])
                    ->when($user, fn ($q) => $q->forUser($user))
                    ->latest('id')
                    ->limit(10)
            )
            ->columns([
                Tables\Columns\TextColumn::make('reference_code')->label('Ref')->searchable(),
                Tables\Columns\TextColumn::make('title')->limit(45),
                Tables\Columns\TextColumn::make('lga.name')->label('LGA'),
                Tables\Columns\TextColumn::make('severity')
                    ->badge()
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'critical' => 'danger',
                        'high' => 'warning',
                        'medium' => 'info',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('lifecycle_status')->label('Lifecycle')->badge(),
                Tables\Columns\TextColumn::make('verification_status')->label('Verification')->badge(),
                Tables\Columns\TextColumn::make('original_reported_at')->label('Reported')->since(),
            ]);
    }
}
