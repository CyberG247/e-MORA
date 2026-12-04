<?php

namespace App\Filament\Resources\ObserverProfileResource\Pages;

use App\Filament\Resources\ObserverProfileResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListObserverProfiles extends ListRecords
{
    protected static string $resource = ObserverProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
