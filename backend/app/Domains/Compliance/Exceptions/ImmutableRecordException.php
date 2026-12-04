<?php

namespace App\Domains\Compliance\Exceptions;

use RuntimeException;

class ImmutableRecordException extends RuntimeException
{
    public static function forModel(string $modelClass): self
    {
        return new self("Records of type [{$modelClass}] are append-only and cannot be modified or deleted.");
    }
}
