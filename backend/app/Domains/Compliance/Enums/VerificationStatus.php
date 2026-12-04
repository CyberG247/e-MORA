<?php

namespace App\Domains\Compliance\Enums;

enum VerificationStatus: string
{
    case SUBMITTED = 'submitted';
    case UNVERIFIED_ALLEGATION = 'unverified_allegation';
    case UNDER_REVIEW = 'under_review';
    case CORROBORATED_OBSERVATION = 'corroborated_observation';
    case VERIFIED_FINDING = 'verified_finding';
    case REFERRED_TO_AUTHORITY = 'referred_to_authority';
    case CLOSED = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => 'Submitted Report',
            self::UNVERIFIED_ALLEGATION => 'Unverified Allegation',
            self::UNDER_REVIEW => 'Under Review',
            self::CORROBORATED_OBSERVATION => 'Corroborated Observation',
            self::VERIFIED_FINDING => 'Verified Finding',
            self::REFERRED_TO_AUTHORITY => 'Referred to Competent Authority',
            self::CLOSED => 'Closed / Resolved',
        };
    }

    public function requiresHumanReview(): bool
    {
        return in_array($this, [
            self::CORROBORATED_OBSERVATION,
            self::VERIFIED_FINDING,
            self::REFERRED_TO_AUTHORITY,
            self::CLOSED,
        ], true);
    }
}
