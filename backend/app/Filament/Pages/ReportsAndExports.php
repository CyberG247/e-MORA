<?php

namespace App\Filament\Pages;

use App\Models\LocalGovernmentArea;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class ReportsAndExports extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-arrow-down';

    protected static ?string $navigationGroup = 'Reporting & GIS';

    protected static ?string $navigationLabel = 'Reports & Exports';

    protected static ?string $title = 'Operational Reports & Governance Exports';

    protected static string $view = 'filament.pages.reports-and-exports';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('reports.export');
    }

    public function getLgas(): Collection
    {
        $user = auth()->user();
        $q = LocalGovernmentArea::query()->orderBy('name');
        if ($user?->assigned_lga_id) {
            $q->where('id', $user->assigned_lga_id);
        }

        return $q->get(['id', 'name']);
    }
}
