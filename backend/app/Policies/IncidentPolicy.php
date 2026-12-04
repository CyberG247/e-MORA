<?php

namespace App\Policies;

use App\Domains\Geography\GeographicScopeService;
use App\Models\Incident;
use App\Models\User;

class IncidentPolicy
{
    public function __construct(private readonly GeographicScopeService $scope)
    {
    }

    public function viewAny(User $user): bool
    {
        return $user->can('incidents.view');
    }

    public function view(User $user, Incident $incident): bool
    {
        return $user->can('incidents.view') && $this->scope->canAccessRecord($user, $incident);
    }

    public function create(User $user): bool
    {
        return ! $user->hasRole('auditor') && $user->can('incidents.create');
    }

    public function update(User $user, Incident $incident): bool
    {
        return ! $user->hasRole('auditor')
            && $user->can('incidents.update')
            && $this->scope->canAccessRecord($user, $incident);
    }

    public function assign(User $user, Incident $incident): bool
    {
        return ! $user->hasRole('auditor')
            && $user->can('incidents.assign')
            && $this->scope->canAccessRecord($user, $incident);
    }

    public function transition(User $user, Incident $incident): bool
    {
        return ! $user->hasRole('auditor')
            && ($user->can('incidents.review') || $user->can('incidents.update') || $user->can('incidents.escalate'))
            && $this->scope->canAccessRecord($user, $incident);
    }

    public function comment(User $user, Incident $incident): bool
    {
        return ! $user->hasRole('auditor')
            && ($user->can('incidents.update') || $user->can('incidents.review'))
            && $this->scope->canAccessRecord($user, $incident);
    }
}
