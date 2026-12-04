<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Intelligence\AiAdvisoryService;
use App\Models\Incident;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiAdvisoryController extends ApiController
{
    public function analyseIncident(Request $request, Incident $incident, AiAdvisoryService $ai): JsonResponse
    {
        abort_unless($request->user()->can('ai.advisory.trigger'), 403);
        $this->authorize('view', $incident);

        $advisory = $ai->analyseIncident($incident, $request->user());

        return $this->respond([
            'incident_public_id' => $incident->public_id,
            'verification_status' => $incident->fresh()->verification_status->value,
            'advisory' => $advisory,
        ]);
    }
}
