<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Evidence\EvidenceService;
use App\Http\Requests\Api\V1\StoreEvidenceRequest;
use App\Models\EvidenceFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceController extends ApiController
{
    public function __construct(private readonly EvidenceService $service)
    {
    }

    public function store(StoreEvidenceRequest $request): JsonResponse
    {
        $this->authorize('upload', EvidenceFile::class);

        $evidence = $this->service->ingest(
            $request->user(),
            $request->file('file'),
            $request->validated()
        );

        return $this->respond($evidence->load('custodyRecords'), 201, [
            'integrity_notice' => 'SHA-256 hash verifies file bit-integrity since ingest; it does not prove content truthfulness.',
        ]);
    }

    public function show(EvidenceFile $evidence): JsonResponse
    {
        $this->authorize('view', $evidence);

        return $this->respond($evidence->load('custodyRecords'));
    }

    public function download(Request $request, EvidenceFile $evidence): StreamedResponse
    {
        $this->authorize('downloadOriginal', $evidence);

        $download = $this->service->prepareOriginalDownload(
            $evidence,
            $request->user(),
            $request->input('justification')
        );

        return Storage::disk($download['disk'])->download($download['path'], $download['filename'], [
            'Content-Type' => $download['mime'],
            'X-Evidence-SHA256' => $evidence->sha256_hash,
        ]);
    }

    public function custody(EvidenceFile $evidence): JsonResponse
    {
        $this->authorize('view', $evidence);

        return $this->respond([
            'evidence_public_id' => $evidence->public_id,
            'sha256_hash' => $evidence->sha256_hash,
            'custody_records' => $evidence->custodyRecords()->orderBy('id')->get(),
            'access_logs' => $evidence->accessLogs()->orderByDesc('id')->get(),
        ]);
    }
}
