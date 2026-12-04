<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\ResultsReview\ResultReviewService;
use App\Http\Requests\Api\V1\ReviewRecordRequest;
use App\Http\Requests\Api\V1\StoreResultDocumentRequest;
use App\Models\ResultDocumentSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResultDocumentController extends ApiController
{
    public function __construct(private readonly ResultReviewService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ResultDocumentSubmission::class);

        $submissions = ResultDocumentSubmission::query()
            ->with(['entries', 'state:id,name', 'lga:id,name', 'ward:id,name', 'pollingUnit:id,code,name'])
            ->forUser($request->user())
            ->latest('id')
            ->paginate(25);

        return $this->respond($submissions);
    }

    public function store(StoreResultDocumentRequest $request): JsonResponse
    {
        $this->authorize('create', ResultDocumentSubmission::class);

        $validated = $request->validated();
        $submission = $this->service->submit(
            $request->user(),
            $validated,
            $validated['entries']
        );

        return $this->respond($submission, 201, [
            'official_result_warning' => 'Transcribed party observation figures only — never official INEC results.',
        ]);
    }

    public function show(ResultDocumentSubmission $submission): JsonResponse
    {
        $this->authorize('view', $submission);

        return $this->respond($submission->load(['entries', 'evidenceFile', 'reviews']));
    }

    public function review(ReviewRecordRequest $request, ResultDocumentSubmission $submission): JsonResponse
    {
        $this->authorize('review', $submission);

        $updated = $this->service->review(
            $submission,
            $request->user(),
            VerificationStatus::from($request->string('verification_status')->toString()),
            $request->string('decision')->toString(),
            $request->string('rationale')->toString()
        );

        return $this->respond($updated);
    }
}
