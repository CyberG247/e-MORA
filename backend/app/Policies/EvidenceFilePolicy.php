<?php

namespace App\Policies;

use App\Domains\Geography\GeographicScopeService;
use App\Models\EvidenceFile;
use App\Models\User;

class EvidenceFilePolicy
{
    public function __construct(private readonly GeographicScopeService $scope)
    {
    }

    public function viewAny(User $user): bool
    {
        return $user->can('evidence.view');
    }

    public function view(User $user, EvidenceFile $evidence): bool
    {
        return $user->can('evidence.view') && $this->scope->canAccessRecord($user, $evidence);
    }

    public function upload(User $user): bool
    {
        return ! $user->hasRole('auditor') && $user->can('evidence.upload');
    }

    public function downloadOriginal(User $user, EvidenceFile $evidence): bool
    {
        return ! $user->hasRole('auditor')
            && $user->can('evidence.download_original')
            && $this->scope->canAccessRecord($user, $evidence);
    }
}
