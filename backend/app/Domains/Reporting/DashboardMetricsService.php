<?php

namespace App\Domains\Reporting;

use App\Domains\Compliance\Enums\IncidentLifecycleStatus;
use App\Domains\Compliance\Enums\SeverityLevel;
use App\Domains\Compliance\Enums\VerificationStatus;
use App\Models\EvidenceFile;
use App\Models\Incident;
use App\Models\LocalGovernmentArea;
use App\Models\Observation;
use App\Models\ObserverProfile;
use App\Models\User;
use App\Models\Ward;

class DashboardMetricsService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function summary(User $user, array $filters = []): array
    {
        $obsQuery = Observation::query()->forUser($user);
        $incQuery = Incident::query()->forUser($user);
        $evQuery = EvidenceFile::query()->forUser($user);
        $observerQuery = ObserverProfile::query()->forUser($user);

        if (! empty($filters['state_id'])) {
            $stateId = (int) $filters['state_id'];
            $obsQuery->where('state_id', $stateId);
            $incQuery->where('state_id', $stateId);
            $evQuery->where('state_id', $stateId);
            $observerQuery->where('state_id', $stateId);
        }

        if (! empty($filters['lga_id'])) {
            $lgaId = (int) $filters['lga_id'];
            $obsQuery->where('lga_id', $lgaId);
            $incQuery->where('lga_id', $lgaId);
            $evQuery->where('lga_id', $lgaId);
            $observerQuery->where('lga_id', $lgaId);
        }

        if (! empty($filters['ward_id'])) {
            $wardId = (int) $filters['ward_id'];
            $obsQuery->where('ward_id', $wardId);
            $incQuery->where('ward_id', $wardId);
            $observerQuery->where('ward_id', $wardId);
        }

        $totalObservers = (clone $observerQuery)->count();
        $activeObservers = (clone $observerQuery)->where('operational_status', 'active')->count();
        $inactiveObservers = max($totalObservers - $activeObservers, 0);

        $totalWards = Ward::query()->count();
        $coveredWards = (clone $obsQuery)->whereNotNull('ward_id')->distinct('ward_id')->count('ward_id');

        return [
            'is_internal_non_official' => true,
            'disclaimer' => config('emora.disclaimer'),
            'observers' => [
                'total' => $totalObservers,
                'active' => $activeObservers,
                'inactive' => $inactiveObservers,
            ],
            'geography' => [
                'participating_lgas' => LocalGovernmentArea::query()->count(),
                'participating_wards' => $totalWards,
                'covered_wards' => $coveredWards,
                'coverage_percent' => $totalWards > 0 ? round(($coveredWards / $totalWards) * 100, 1) : 0.0,
            ],
            'observations' => [
                'received' => (clone $obsQuery)->count(),
                'awaiting_review' => (clone $obsQuery)->whereIn('verification_status', [
                    VerificationStatus::SUBMITTED->value,
                    VerificationStatus::UNVERIFIED_ALLEGATION->value,
                    VerificationStatus::UNDER_REVIEW->value,
                ])->count(),
                'verified' => (clone $obsQuery)->where('verification_status', VerificationStatus::VERIFIED_FINDING->value)->count(),
            ],
            'incidents' => [
                'open' => (clone $incQuery)->whereNotIn('lifecycle_status', [
                    IncidentLifecycleStatus::RESOLVED->value,
                    IncidentLifecycleStatus::CLOSED->value,
                ])->count(),
                'critical' => (clone $incQuery)->where('severity', SeverityLevel::CRITICAL->value)->count(),
                'resolved' => (clone $incQuery)->whereIn('lifecycle_status', [
                    IncidentLifecycleStatus::RESOLVED->value,
                    IncidentLifecycleStatus::CLOSED->value,
                ])->count(),
            ],
            'evidence_submitted' => (clone $evQuery)->count(),
            'system_health' => 'operational',
        ];
    }
}
