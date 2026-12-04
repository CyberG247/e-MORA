<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Sync\OfflineSyncService;
use App\Http\Requests\Api\V1\SyncBatchRequest;
use App\Models\Incident;
use App\Models\Observation;
use Illuminate\Http\JsonResponse;

class SyncController extends ApiController
{
    public function batch(SyncBatchRequest $request, OfflineSyncService $sync): JsonResponse
    {
        $validated = $request->validated();

        if ($validated['entity_type'] === 'observations') {
            $this->authorize('create', Observation::class);
        } else {
            $this->authorize('create', Incident::class);
        }

        $summary = $sync->processBatch(
            $request->user(),
            $validated['entity_type'],
            $validated['items'],
            $validated['device_registration_id'] ?? null
        );

        return $this->respond($summary);
    }
}
