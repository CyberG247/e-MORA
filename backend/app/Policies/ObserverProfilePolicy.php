<?php

namespace App\Policies;

use App\Domains\Geography\GeographicScopeService;
use App\Models\ObserverProfile;
use App\Models\User;

class ObserverProfilePolicy
{
    public function __construct(private readonly GeographicScopeService $scope)
    {
    }

    public function viewAny(User $user): bool
    {
        return $user->can('observers.view');
    }

    public function view(User $user, ObserverProfile $observer): bool
    {
        return $user->can('observers.view') && $this->scope->canAccessRecord($user, $observer);
    }

    public function create(User $user): bool
    {
        return ! $user->hasRole('auditor') && $user->can('observers.create');
    }

    public function update(User $user, ObserverProfile $observer): bool
    {
        return ! $user->hasRole('auditor')
            && $user->can('observers.update')
            && $this->scope->canAccessRecord($user, $observer);
    }

    public function approve(User $user, ObserverProfile $observer): bool
    {
        return ! $user->hasRole('auditor')
            && $user->can('observers.approve')
            && $this->scope->canAccessRecord($user, $observer);
    }
}
