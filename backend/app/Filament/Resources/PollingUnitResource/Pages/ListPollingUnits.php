<?php

namespace App\Filament\Resources\PollingUnitResource\Pages;

use App\Domains\Geography\GeographyCsvImportService;
use App\Filament\Resources\PollingUnitResource;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPollingUnits extends ListRecords
{
    protected static string $resource = PollingUnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\Action::make('csvImport')
                ->label('Import CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->visible(fn () => (bool) auth()->user()?->can('geography.import') && ! auth()->user()?->hasRole('auditor'))
                ->form([
                    Forms\Components\Textarea::make('csv')
                        ->label('CSV Payload (state_code,state_name,lga_code,lga_name,ward_code,ward_name,pu_code,pu_name,latitude,longitude,data_source)')
                        ->rows(6)
                        ->required(),
                    Forms\Components\Toggle::make('dry_run')
                        ->label('Dry Run (Validate without writing)')
                        ->default(true),
                ])
                ->action(function (array $data, GeographyCsvImportService $importer): void {
                    $result = $importer->import($data['csv'], auth()->user(), (bool) $data['dry_run']);

                    Notification::make()
                        ->title($result['errors'] === [] ? 'CSV Import Processed' : 'CSV Validation Errors')
                        ->body("Total: {$result['total_rows']}, Valid: {$result['valid_rows']}, Imported: {$result['imported_polling_units']}, Errors: ".count($result['errors']))
                        ->color($result['errors'] === [] ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }
}
