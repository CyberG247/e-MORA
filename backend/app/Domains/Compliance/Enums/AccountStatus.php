<?php

namespace App\Domains\Compliance\Enums;

enum AccountStatus: string
{
    case PENDING_APPROVAL = 'pending_approval';
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
    case EXPIRED = 'expired';
    case DEACTIVATED = 'deactivated';
}
