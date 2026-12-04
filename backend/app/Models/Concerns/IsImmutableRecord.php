<?php

namespace App\Models\Concerns;

use App\Domains\Compliance\Exceptions\ImmutableRecordException;

trait IsImmutableRecord
{
    public static function bootIsImmutableRecord(): void
    {
        static::updating(function ($model): void {
            throw ImmutableRecordException::forModel($model::class);
        });

        static::deleting(function ($model): void {
            throw ImmutableRecordException::forModel($model::class);
        });
    }
}
