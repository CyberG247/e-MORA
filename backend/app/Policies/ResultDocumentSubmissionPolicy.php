<?php

namespace App\Policies;

use App\Domains\Geography\GeographicScopeService;
use App\Models\ResultDocumentSubmission;
use App\Models\User;

class ResultDocumentSubmissionPolicy
{
    public function __construct(private readonly GeographicScopeService $scope)
    {
    }

    public function viewAny(User $user): bool
    {
        return $user->can('results.view');
    }

    public function view(User $user, ResultDocumentSubmission $submission): bool
    {
        return $user->can('results.view') && $this->scope->canAccessRecord($user, $submission);
    }

    public function create(User $user): bool
    {
        return ! $user->hasRole('auditor') && ($user->can('results.submit') || $user->can('results.transcribe'));
    }

    public function review(User $user, ResultDocumentSubmission $submission): bool
    {
        return ! $user->hasRole('auditor')
            && $user->can('results.review')
            && $this->scope->canAccessRecord($user, $submission);
    }
}
