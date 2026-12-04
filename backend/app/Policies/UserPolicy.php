<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $target): bool
    {
        return $user->id === $target->id || $user->can('users.view');
    }

    public function create(User $user): bool
    {
        return ! $user->hasRole('auditor') && $user->can('users.create');
    }

    public function update(User $user, User $target): bool
    {
        return ! $user->hasRole('auditor') && $user->can('users.update');
    }

    public function approve(User $user, User $target): bool
    {
        return ! $user->hasRole('auditor') && $user->can('users.approve');
    }
}
