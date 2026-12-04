<?php

namespace App\Domains\ResultsReview;

use App\Domains\Audit\AuditService;
use App\Domains\Audit\CorrelationContext;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Compliance\VerificationStateMachine;
use App\Models\EvidenceFile;
use App\Models\ResultDocumentEntry;
use App\Models\ResultDocumentSubmission;
use App\Models\ReviewRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ResultReviewService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly CorrelationContext $correlation,
        private readonly VerificationStateMachine $stateMachine
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{entry_key: string, entry_label: string, recorded_value_raw: string, recorded_numeric_value?: ?int, transcription_notes?: ?string}>  $entries
     */
    public function submit(User $actor, array $data, array $entries): ResultDocumentSubmission
    {
        return DB::transaction(function () use ($actor, $data, $entries): ResultDocumentSubmission {
            $evidence = EvidenceFile::query()->findOrFail($data['evidence_file_id']);

            $submission = ResultDocumentSubmission::query()->create([
                'public_id' => (string) Str::uuid(),
                'evidence_file_id' => $evidence->id,
                'submitted_by_user_id' => $actor->id,
                'state_id' => $data['state_id'],
                'lga_id' => $data['lga_id'],
                'ward_id' => $data['ward_id'],
                'polling_unit_id' => $data['polling_unit_id'] ?? null,
                'stated_location_text' => (string) $data['stated_location_text'],
                'stated_source' => (string) $data['stated_source'],
                'document_type' => (string) ($data['document_type'] ?? 'observer_tally_sheet'),
                'received_at' => $data['received_at'] ?? now(),
                'verification_status' => VerificationStatus::SUBMITTED,
                'discrepancy_flagged' => false,
                'is_official_result' => false,
            ]);

            foreach ($entries as $entry) {
                ResultDocumentEntry::query()->create([
                    'submission_id' => $submission->id,
                    'entry_key' => (string) $entry['entry_key'],
                    'entry_label' => (string) $entry['entry_label'],
                    'recorded_value_raw' => (string) $entry['recorded_value_raw'],
                    'recorded_numeric_value' => $entry['recorded_numeric_value'] ?? (is_numeric($entry['recorded_value_raw']) ? (int) $entry['recorded_value_raw'] : null),
                    'transcribed_by_user_id' => $actor->id,
                    'transcription_notes' => $entry['transcription_notes'] ?? null,
                ]);
            }

            $submission = $this->detectAndFlagDiscrepancies($submission);

            $this->audit->record('result_document.submitted', $actor, $submission, null, [
                'polling_unit_id' => $submission->polling_unit_id,
                'discrepancy_flagged' => $submission->discrepancy_flagged,
                'entry_count' => count($entries),
            ]);

            return $submission->load('entries');
        });
    }

    public function review(
        ResultDocumentSubmission $submission,
        User $reviewer,
        VerificationStatus $newStatus,
        string $decision,
        string $rationale
    ): ResultDocumentSubmission {
        return DB::transaction(function () use ($submission, $reviewer, $newStatus, $decision, $rationale): ResultDocumentSubmission {
            $previous = $submission->verification_status;
            $this->stateMachine->assertCanTransitionVerification($previous, $newStatus, $reviewer);

            $submission->update([
                'verification_status' => $newStatus,
                'discrepancy_flagged' => $decision === 'flag_discrepancy' ? true : $submission->discrepancy_flagged,
                'is_official_result' => false,
            ]);

            ReviewRecord::query()->create([
                'reviewable_type' => ResultDocumentSubmission::class,
                'reviewable_id' => $submission->id,
                'reviewer_user_id' => $reviewer->id,
                'previous_status' => $previous->value,
                'new_status' => $newStatus->value,
                'decision' => $decision,
                'rationale' => $rationale,
                'ai_advisory_referenced' => false,
                'correlation_id' => $this->correlation->get(),
                'created_at' => now(),
            ]);

            $this->audit->record(
                'result_document.reviewed',
                $reviewer,
                $submission,
                ['verification_status' => $previous->value],
                ['verification_status' => $newStatus->value, 'decision' => $decision]
            );

            return $submission->fresh('entries');
        });
    }

    private function detectAndFlagDiscrepancies(ResultDocumentSubmission $submission): ResultDocumentSubmission
    {
        if ($submission->polling_unit_id === null) {
            return $submission;
        }

        $peers = ResultDocumentSubmission::query()
            ->with('entries')
            ->where('polling_unit_id', $submission->polling_unit_id)
            ->where('id', '!=', $submission->id)
            ->get();

        if ($peers->isEmpty()) {
            return $submission;
        }

        $currentMap = $submission->entries()->pluck('recorded_value_raw', 'entry_key')->all();
        $differences = [];

        foreach ($peers as $peer) {
            $peerMap = $peer->entries->pluck('recorded_value_raw', 'entry_key')->all();
            $keys = array_unique(array_merge(array_keys($currentMap), array_keys($peerMap)));

            foreach ($keys as $key) {
                $currVal = $currentMap[$key] ?? null;
                $peerVal = $peerMap[$key] ?? null;
                if ($currVal !== $peerVal) {
                    $differences[] = "{$key}: {$currVal} vs {$peerVal} (peer {$peer->public_id})";
                }
            }

            if ($differences !== []) {
                $peer->update([
                    'discrepancy_flagged' => true,
                    'discrepancy_summary' => 'Requires human review: conflicting transcribed figures with submission '.$submission->public_id,
                ]);
            }
        }

        if ($differences !== []) {
            $submission->update([
                'discrepancy_flagged' => true,
                'discrepancy_summary' => 'Requires human review: '.implode('; ', array_slice($differences, 0, 5)),
            ]);
        }

        return $submission->fresh();
    }
}
