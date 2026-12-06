<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Revoked = 'revoked';
}
