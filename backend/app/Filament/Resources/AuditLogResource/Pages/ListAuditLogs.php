<?php

namespace App\Filament\Resources\AuditLogResource\Pages;

use App\Domains\Audit\AuditService;
use App\Filament\Resources\AuditLogResource;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('verifyChain')
                ->label('Verify Hash Chain')
                ->icon('heroicon-o-shield-check')
                ->color('primary')
                ->visible(fn () => (bool) auth()->user()?->can('audit.verify'))
                ->action(function (AuditService $audit): void {
                    $result = $audit->verifyChain();
                    Notification::make()
                        ->title($result['valid'] ? 'Audit Chain Intact' : 'Tamper Detected')
                        ->body("Checked {$result['checked']} entries.")
                        ->color($result['valid'] ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }
}
