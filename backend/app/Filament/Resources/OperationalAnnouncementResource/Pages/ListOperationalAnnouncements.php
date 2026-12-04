<?php

namespace App\Filament\Resources\OperationalAnnouncementResource\Pages;

use App\Filament\Resources\OperationalAnnouncementResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListOperationalAnnouncements extends ListRecords
{
    protected static string $resource = OperationalAnnouncementResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
