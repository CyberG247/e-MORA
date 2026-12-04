<?php

namespace App\Domains\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request as RequestFacade;

class AuditService
{
    public function __construct(private readonly CorrelationContext $correlation)
    {
    }

    /**
     * Record a tamper-evident hash-chained audit entry.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        string $action,
        ?User $actor = null,
        ?Model $auditable = null,
        ?array $before = null,
        ?array $after = null,
        array $metadata = []
    ): AuditLog {
        return DB::transaction(function () use ($action, $actor, $auditable, $before, $after, $metadata): AuditLog {
            $latest = AuditLog::query()->orderByDesc('id')->lockForUpdate()->first();
            $prevHash = $latest?->entry_hash ?? str_repeat('0', 64);
            $createdAt = CarbonImmutable::now('UTC')->startOfSecond();

            $payload = [
                'user_id' => $actor?->id,
                'action' => $action,
                'auditable_type' => $auditable ? $auditable::class : null,
                'auditable_id' => $auditable?->getKey(),
                'before_values' => $before,
                'after_values' => $after,
                'metadata' => $metadata,
                'correlation_id' => $this->correlation->get(),
                'created_at_utc' => $createdAt->format('Y-m-d\TH:i:s\Z'),
            ];

            $entryHash = $this->computeHash($prevHash, $payload);

            return AuditLog::query()->create([
                'user_id' => $payload['user_id'],
                'action' => $payload['action'],
                'auditable_type' => $payload['auditable_type'],
                'auditable_id' => $payload['auditable_id'],
                'before_values' => $payload['before_values'],
                'after_values' => $payload['after_values'],
                'metadata' => $payload['metadata'],
                'correlation_id' => $payload['correlation_id'],
                'ip_address' => RequestFacade::ip(),
                'user_agent' => substr((string) RequestFacade::userAgent(), 0, 512) ?: null,
                'prev_hash' => $prevHash,
                'entry_hash' => $entryHash,
                'created_at' => $createdAt,
            ]);
        });
    }

    /**
     * Verify the entire hash chain from genesis to latest row.
     *
     * @return array{valid: bool, checked: int, broken_ids: list<int>}
     */
    public function verifyChain(): array
    {
        $expectedPrev = str_repeat('0', 64);
        $checked = 0;
        $broken = [];

        AuditLog::query()
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$expectedPrev, &$checked, &$broken): void {
                foreach ($rows as $row) {
                    $checked++;
                    $payload = [
                        'user_id' => $row->user_id,
                        'action' => $row->action,
                        'auditable_type' => $row->auditable_type,
                        'auditable_id' => $row->auditable_id,
                        'before_values' => $row->before_values,
                        'after_values' => $row->after_values,
                        'metadata' => $row->metadata ?? [],
                        'correlation_id' => $row->correlation_id,
                        'created_at_utc' => $row->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
                    ];

                    $expectedHash = $this->computeHash($expectedPrev, $payload);

                    if (! hash_equals($expectedPrev, (string) $row->prev_hash) || ! hash_equals($expectedHash, (string) $row->entry_hash)) {
                        $broken[] = (int) $row->id;
                    }

                    $expectedPrev = (string) $row->entry_hash;
                }
            });

        return [
            'valid' => count($broken) === 0,
            'checked' => $checked,
            'broken_ids' => $broken,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function computeHash(string $prevHash, array $payload): string
    {
        $normalized = $this->normalizeForJson($payload);
        $canonical = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $prevHash.'|'.$canonical);
    }

    private function normalizeForJson(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn ($item) => $this->normalizeForJson($item), $value);
        }

        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = $this->normalizeForJson($v);
        }

        return $value;
    }
}
