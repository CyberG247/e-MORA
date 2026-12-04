<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Incidents\IncidentService;
use App\Http\Requests\Api\V1\StoreIncidentRequest;
use App\Http\Requests\Api\V1\TransitionIncidentRequest;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncidentController extends ApiController
{
    public function __construct(private readonly IncidentService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Incident::class);

        $incidents = Incident::query()
            ->with(['category:id,name,slug', 'state:id,name', 'lga:id,name', 'ward:id,name'])
            ->forUser($request->user())
            ->latest('id')
            ->paginate(25);

        return $this->respond($incidents);
    }

    public function store(StoreIncidentRequest $request): JsonResponse
    {
        $this->authorize('create', Incident::class);

        $result = $this->service->report($request->user(), $request->validated());

        return $this->respond(
            $result['incident'],
            $result['deduplicated'] ? 200 : 201,
            ['deduplicated' => $result['deduplicated']]
        );
    }

    public function show(Incident $incident): JsonResponse
    {
        $this->authorize('view', $incident);

        return $this->respond($incident->load([
            'category',
            'state',
            'lga',
            'ward',
            'pollingUnit',
            'assignments.assignee:id,public_id,name',
            'comments.user:id,public_id,name',
            'statusHistories',
            'evidenceFiles',
            'reviews',
        ]));
    }

    public function assign(Request $request, Incident $incident): JsonResponse
    {
        $this->authorize('assign', $incident);

        $validated = $request->validate([
            'assigned_to_user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $assignee = User::query()->findOrFail($validated['assigned_to_user_id']);
        $assignment = $this->service->assign($incident, $assignee, $request->user(), $validated['notes'] ?? null);

        return $this->respond($assignment, 201);
    }

    public function transition(TransitionIncidentRequest $request, Incident $incident): JsonResponse
    {
        $this->authorize('transition', $incident);

        $lifecycle = $request->filled('lifecycle_status')
            ? IncidentLifecycleStatus::from($request->string('lifecycle_status')->toString())
            : null;
        $verification = $request->filled('verification_status')
            ? VerificationStatus::from($request->string('verification_status')->toString())
            : null;

        $updated = $this->service->transition(
            $incident,
            $request->user(),
            $lifecycle,
            $verification,
            $request->string('reason')->toString(),
            $request->input('resolution_notes')
        );

        return $this->respond($updated);
    }

    public function storeComment(Request $request, Incident $incident): JsonResponse
    {
        $this->authorize('comment', $incident);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:4000'],
            'visibility' => ['nullable', 'in:internal,compliance,observer_reply'],
        ]);

        $comment = $this->service->addComment(
            $incident,
            $request->user(),
            $validated['body'],
            $validated['visibility'] ?? 'internal'
        );

        return $this->respond($comment, 201);
    }
}
