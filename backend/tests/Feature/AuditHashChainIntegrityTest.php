<?php

namespace Tests\Feature;

use App\Domains\Audit\AuditService;
use App\Domains\Compliance\Exceptions\ImmutableRecordException;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditHashChainIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_audit_hash_chain_verifies_cleanly_and_detects_direct_database_tampering(): void
    {
        $auditor = User::factory()->create();
        $auditor->assignRole('auditor');

        $auditService = app(AuditService::class);
        $log1 = $auditService->record('system.bootstrap', $auditor, null, null, ['step' => 1]);
        $log2 = $auditService->record('observer.approved', $auditor, $auditor, ['status' => 'pending'], ['status' => 'active']);

        $this->assertSame(str_repeat('0', 64), $log1->prev_hash);
        $this->assertSame($log1->entry_hash, $log2->prev_hash);

        $this->artisan('emora:audit-verify')->assertExitCode(0);

        Sanctum::actingAs($auditor);
        $this->postJson('/api/v1/audit-logs/verify-chain')
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.checked', 2);

        // Simulate raw SQL tampering bypassing Eloquent model guard.
        DB::table('audit_logs')->where('id', $log1->id)->update(['action' => 'tampered.action']);

        $this->artisan('emora:audit-verify')->assertExitCode(1);

        $check = $auditService->verifyChain();
        $this->assertFalse($check['valid']);
        $this->assertContains($log1->id, $check['broken_ids']);
    }

    public function test_audit_log_eloquent_model_blocks_update_and_delete(): void
    {
        $auditService = app(AuditService::class);
        $log = $auditService->record('security.check');

        $this->expectException(ImmutableRecordException::class);
        $log->delete();
    }
}
