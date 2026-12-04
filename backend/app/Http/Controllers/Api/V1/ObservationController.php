<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Observations\ObservationService;
use App\Http\Requests\Api\V1\ReviewRecordRequest;
use App\Http\Requests\Api\V1\StoreObservationRequest;
use App\Models\Observation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ObservationController extends ApiController
{
    public function __construct(private readonly ObservationService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Observation::class);

        $observations = Observation::query()
            ->with(['state:id,name', 'lga:id,name', 'ward:id,name'])
            ->forUser($request->user())
            ->latest('id')
            ->paginate(25);

        return $this->respond($observations);
    }

    public function store(StoreObservationRequest $request): JsonResponse
    {
        $this->authorize('create', Observation::class);

        $result = $this->service->submit($request->user(), $request->validated());

        return $this->respond(
            $result['observation'],
            $result['deduplicated'] ? 200 : 201,
            ['deduplicated' => $result['deduplicated']]
        );
    }

    public function show(Observation $observation): JsonResponse
    {
        $this->authorize('view', $observation);

        return $this->respond($observation->load(['state', 'lga', 'ward', 'pollingUnit', 'evidenceFiles', 'reviews']));
    }

    public function review(ReviewRecordRequest $request, Observation $observation): JsonResponse
    {
        $this->authorize('review', $observation);

        $updated = $this->service->review(
            $observation,
            $request->user(),
            VerificationStatus::from($request->string('verification_status')->toString()),
            $request->string('decision')->toString(),
            $request->string('rationale')->toString()
        );

        return $this->respond($updated);
    }
}
