<?php

namespace App\Domains\Sync;

use App\Domains\Audit\AuditService;
use App\Domains\Incidents\IncidentService;
use App\Domains\Observations\ObservationService;
use App\Models\SynchronisationLog;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

class OfflineSyncService
{
    public function __construct(
        private readonly ObservationService $observations,
        private readonly IncidentService $incidents,
        private readonly AuditService $audit
    ) {
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public function processBatch(User $actor, string $entityType, array $items, ?int $deviceId = null): array
    {
        $startedAt = now();
        $batchUuid = (string) Str::uuid();
        $accepted = 0;
        $deduplicated = 0;
        $rejected = 0;
        $errors = [];
        $results = [];

        foreach ($items as $idx => $item) {
            try {
                if ($entityType === 'observations') {
                    $res = $this->observations->submit($actor, $item);
                    if ($res['deduplicated']) {
                        $deduplicated++;
                    } else {
                        $accepted++;
                    }
                    $results[] = [
                        'client_uuid' => $res['observation']->client_uuid,
                        'public_id' => $res['observation']->public_id,
                        'status' => $res['deduplicated'] ? 'deduplicated' : 'accepted',
                    ];
                } elseif ($entityType === 'incidents') {
                    $res = $this->incidents->report($actor, $item);
                    if ($res['deduplicated']) {
                        $deduplicated++;
                    } else {
                        $accepted++;
                    }
                    $results[] = [
                        'client_uuid' => $res['incident']->client_uuid,
                        'public_id' => $res['incident']->public_id,
                        'reference_code' => $res['incident']->reference_code,
                        'status' => $res['deduplicated'] ? 'deduplicated' : 'accepted',
                    ];
                }
            } catch (Throwable $e) {
                $rejected++;
                $errors[] = ['index' => $idx, 'client_uuid' => $item['client_uuid'] ?? null, 'error' => $e->getMessage()];
            }
        }

        $log = SynchronisationLog::query()->create([
            'user_id' => $actor->id,
            'device_registration_id' => $deviceId,
            'batch_uuid' => $batchUuid,
            'client_uuid' => $items[0]['client_uuid'] ?? null,
            'entity_type' => $entityType,
            'items_received' => count($items),
            'items_accepted' => $accepted,
            'items_deduplicated' => $deduplicated,
            'items_rejected' => $rejected,
            'error_summary' => $errors ?: null,
            'started_at' => $startedAt,
            'completed_at' => now(),
            'created_at' => now(),
        ]);

        $this->audit->record('sync.batch_processed', $actor, $log, null, [
            'batch_uuid' => $batchUuid,
            'entity_type' => $entityType,
            'accepted' => $accepted,
            'deduplicated' => $deduplicated,
            'rejected' => $rejected,
        ]);

        return [
            'batch_uuid' => $batchUuid,
            'items_received' => count($items),
            'items_accepted' => $accepted,
            'items_deduplicated' => $deduplicated,
            'items_rejected' => $rejected,
            'results' => $results,
            'errors' => $errors,
        ];
    }
}
