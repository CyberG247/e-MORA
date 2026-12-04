<?php

namespace App\Models\Concerns;

use App\Domains\Geography\GeographicScopeService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

trait HasGeographicScope
{
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return app(GeographicScopeService::class)->applyScope($query, $user, $this->getTable());
    }
}
