<?php

namespace App\Domains\Compliance\Exceptions;

use RuntimeException;

class ImmutableFieldException extends RuntimeException
{
    public static function forField(string $modelClass, string $field): self
    {
        return new self("Field [{$field}] on [{$modelClass}] is immutable after initial creation.");
    }
}
