<?php

namespace App\Policies;

use App\Domains\Geography\GeographicScopeService;
use App\Models\Observation;
use App\Models\User;

class ObservationPolicy
{
    public function __construct(private readonly GeographicScopeService $scope)
    {
    }

    public function viewAny(User $user): bool
    {
        return $user->can('observations.view');
    }

    public function view(User $user, Observation $observation): bool
    {
        return $user->can('observations.view') && $this->scope->canAccessRecord($user, $observation);
    }

    public function create(User $user): bool
    {
        return ! $user->hasRole('auditor') && $user->can('observations.create');
    }

    public function review(User $user, Observation $observation): bool
    {
        return ! $user->hasRole('auditor')
            && $user->can('observations.review')
            && $this->scope->canAccessRecord($user, $observation);
    }
}
