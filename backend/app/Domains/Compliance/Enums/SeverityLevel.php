<?php

namespace App\Domains\Compliance\Enums;

enum SeverityLevel: string
{
    case LOW = 'low';
    case MEDIUM = 'medium';
    case HIGH = 'high';
    case CRITICAL = 'critical';
}
