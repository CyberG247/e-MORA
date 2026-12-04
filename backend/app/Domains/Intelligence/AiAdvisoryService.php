<?php

namespace App\Domains\Intelligence;

use App\Domains\Audit\AuditService;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Throwable;

class AiAdvisoryService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    /**
     * Request strictly advisory NLP analysis for an incident without altering verification/lifecycle status.
     *
     * @return array<string, mixed>
     */
    public function analyseIncident(Incident $incident, User $actor): array
    {
        if (! config('emora.ai_service.enabled', true)) {
            return $this->unavailablePayload('AI advisory service is disabled.');
        }

        $baseUrl = rtrim((string) config('emora.ai_service.base_url'), '/');
        $token = (string) config('emora.ai_service.token');
        $timeout = (int) config('emora.ai_service.timeout_seconds', 5);

        try {
            $headers = ['X-EMORA-AI-TOKEN' => $token];

            $catRes = Http::timeout($timeout)->withHeaders($headers)
                ->post("{$baseUrl}/api/v1/categorise", [
                    'title' => $incident->title,
                    'text' => $incident->description,
                ]);

            $sumRes = Http::timeout($timeout)->withHeaders($headers)
                ->post("{$baseUrl}/api/v1/summarise", [
                    'text' => $incident->description,
                    'max_sentences' => 2,
                ]);

            if (! $catRes->successful() || ! $sumRes->successful()) {
                return $this->unavailablePayload('AI advisory service returned a non-200 status.');
            }

            $payload = [
                'machine_generated_advisory' => true,
                'requires_human_review' => true,
                'advisory_disclaimer' => $catRes->json('advisory_disclaimer')
                    ?? 'Machine-generated advisory assistance only. Requires human review.',
                'categorisation' => $catRes->json(),
                'summary' => $sumRes->json('summary'),
                'generated_at' => now()->toIso8601String(),
            ];

            $incident->update(['ai_advisory_payload' => $payload]);

            $this->audit->record('incident.ai_advisory_generated', $actor, $incident, null, [
                'suggested_category' => $catRes->json('suggested_category'),
                'machine_generated_advisory' => true,
            ]);

            return $payload;
        } catch (Throwable $e) {
            return $this->unavailablePayload('AI advisory service unavailable: '.$e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function unavailablePayload(string $reason): array
    {
        return [
            'machine_generated_advisory' => true,
            'requires_human_review' => true,
            'available' => false,
            'message' => $reason,
        ];
    }
}
