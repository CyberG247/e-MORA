<?php

namespace App\Domains\Audit;

use Illuminate\Support\Str;

class CorrelationContext
{
    private ?string $correlationId = null;

    public function get(): string
    {
        if ($this->correlationId === null) {
            $this->correlationId = (string) Str::uuid();
        }

        return $this->correlationId;
    }

    public function set(string $correlationId): void
    {
        $this->correlationId = $correlationId;
    }

    public function reset(): void
    {
        $this->correlationId = null;
    }
}
