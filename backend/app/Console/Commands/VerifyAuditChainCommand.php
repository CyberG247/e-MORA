<?php

namespace App\Console\Commands;

use App\Domains\Audit\AuditService;
use Illuminate\Console\Command;

class VerifyAuditChainCommand extends Command
{
    protected $signature = 'emora:audit-verify';

    protected $description = 'Verify the tamper-evident SHA-256 hash chain integrity of audit_logs';

    public function handle(AuditService $auditService): int
    {
        $result = $auditService->verifyChain();

        if ($result['valid']) {
            $this->info("Audit hash chain verified cleanly ({$result['checked']} entries checked).");

            return self::SUCCESS;
        }

        $ids = implode(', ', $result['broken_ids']);
        $this->error("Audit hash chain integrity FAILURE! Broken entry ID(s): {$ids} ({$result['checked']} checked).");

        return self::FAILURE;
    }
}
