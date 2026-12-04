<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Incidents\EmergencyAlertService;
use App\Http\Requests\Api\V1\StoreEmergencyAlertRequest;
use App\Models\EmergencyAlert;
use App\Models\Incident;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmergencyAlertController extends ApiController
{
    public function __construct(private readonly EmergencyAlertService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Incident::class);

        $query = EmergencyAlert::query()
            ->with([
                'incident:id,public_id,reference_code,title,severity,lifecycle_status,verification_status',
                'reporter:id,public_id,name,phone',
                'observerProfile:id,observer_code',
                'lga:id,name',
                'ward:id,name',
                'pollingUnit:id,code,name',
                'acknowledgedBy:id,name',
            ])
            ->forUser($request->user())
            ->latest('triggered_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        return $this->respond($query->paginate(25));
    }

    public function store(StoreEmergencyAlertRequest $request): JsonResponse
    {
        $this->authorize('create', Incident::class);

        $result = $this->service->trigger($request->user(), $request->validated());

        return $this->respond(
            [
                'alert' => $result['alert'],
                'incident' => $result['incident'],
            ],
            $result['deduplicated'] ? 200 : 201,
            ['deduplicated' => $result['deduplicated']]
        );
    }

    public function acknowledge(Request $request, EmergencyAlert $alert): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->service->acknowledge($alert, $request->user(), $validated['notes'] ?? null);

        return $this->respond($updated);
    }
}
