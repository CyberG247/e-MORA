<?php

namespace App\Filament\Widgets;

use App\Domains\Audit\AuditService;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

class AuditIntegrityWidget extends Widget
{
    protected static string $view = 'filament.widgets.audit-integrity-widget';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public bool $chainValid = true;

    public int $checkedCount = 0;

    public function mount(): void
    {
        $this->refreshChainStatus();
    }

    public function refreshChainStatus(): void
    {
        $res = app(AuditService::class)->verifyChain();
        $this->chainValid = $res['valid'];
        $this->checkedCount = $res['checked'];
    }

    public function verifyNow(): void
    {
        $this->refreshChainStatus();

        Notification::make()
            ->title($this->chainValid ? 'Audit Hash Chain Verified' : 'Audit Hash Chain Integrity Failure')
            ->body("{$this->checkedCount} ledger entries checked.")
            ->color($this->chainValid ? 'success' : 'danger')
            ->send();
    }
}
