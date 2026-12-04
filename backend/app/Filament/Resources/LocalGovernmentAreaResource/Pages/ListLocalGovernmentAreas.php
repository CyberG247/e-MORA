<?php

namespace App\Filament\Resources\LocalGovernmentAreaResource\Pages;

use App\Filament\Resources\LocalGovernmentAreaResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListLocalGovernmentAreas extends ListRecords
{
    protected static string $resource = LocalGovernmentAreaResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
