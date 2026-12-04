<?php

namespace App\Domains\Compliance\Enums;

enum IncidentLifecycleStatus: string
{
    case SUBMITTED = 'submitted';
    case RECEIVED = 'received';
    case ASSIGNED = 'assigned';
    case UNDER_REVIEW = 'under_review';
    case VERIFIED = 'verified';
    case UNVERIFIED = 'unverified';
    case ESCALATED = 'escalated';
    case RESOLVED = 'resolved';
    case CLOSED = 'closed';

    public function isOpen(): bool
    {
        return ! in_array($this, [self::RESOLVED, self::CLOSED], true);
    }
}
