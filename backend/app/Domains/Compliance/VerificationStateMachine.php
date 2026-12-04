<?php

namespace App\Domains\Compliance;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Domains\Compliance\Exceptions\InvalidStateTransitionException;
use App\Models\User;

class VerificationStateMachine
{
    /**
     * @var array<string, list<string>>
     */
    private const ALLOWED_VERIFICATION_TRANSITIONS = [
        'submitted' => ['unverified_allegation', 'under_review'],
        'unverified_allegation' => ['under_review', 'closed'],
        'under_review' => ['unverified_allegation', 'corroborated_observation', 'closed'],
        'corroborated_observation' => ['verified_finding', 'under_review', 'closed'],
        'verified_finding' => ['referred_to_authority', 'closed'],
        'referred_to_authority' => ['closed'],
        'closed' => [],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ALLOWED_LIFECYCLE_TRANSITIONS = [
        'submitted' => ['received', 'assigned', 'under_review'],
        'received' => ['assigned', 'under_review'],
        'assigned' => ['under_review', 'escalated'],
        'under_review' => ['verified', 'unverified', 'escalated', 'resolved', 'closed'],
        'verified' => ['escalated', 'resolved', 'closed'],
        'unverified' => ['under_review', 'resolved', 'closed'],
        'escalated' => ['under_review', 'verified', 'resolved', 'closed'],
        'resolved' => ['closed', 'under_review'],
        'closed' => [],
    ];

    public function assertCanTransitionVerification(
        VerificationStatus $from,
        VerificationStatus $to,
        ?User $actor = null
    ): void {
        if ($from === $to) {
            return;
        }

        $allowed = self::ALLOWED_VERIFICATION_TRANSITIONS[$from->value] ?? [];
        if (! in_array($to->value, $allowed, true)) {
            throw new InvalidStateTransitionException(
                "Invalid verification status transition from [{$from->value}] to [{$to->value}]."
            );
        }

        if ($to->requiresHumanReview() && $actor === null) {
            throw new InvalidStateTransitionException(
                "Verification status [{$to->value}] requires an authenticated human reviewer."
            );
        }
    }

    public function assertCanTransitionLifecycle(
        IncidentLifecycleStatus $from,
        IncidentLifecycleStatus $to
    ): void {
        if ($from === $to) {
            return;
        }

        $allowed = self::ALLOWED_LIFECYCLE_TRANSITIONS[$from->value] ?? [];
        if (! in_array($to->value, $allowed, true)) {
            throw new InvalidStateTransitionException(
                "Invalid incident lifecycle transition from [{$from->value}] to [{$to->value}]."
            );
        }
    }
}
