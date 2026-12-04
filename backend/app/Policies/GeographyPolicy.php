<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class GeographyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('geography.view');
    }

    public function view(User $user, Model $geo): bool
    {
        return $user->can('geography.view');
    }

    public function manage(User $user): bool
    {
        return ! $user->hasRole('auditor') && $user->can('geography.manage');
    }

    public function import(User $user): bool
    {
        return ! $user->hasRole('auditor') && $user->can('geography.import');
    }
}
