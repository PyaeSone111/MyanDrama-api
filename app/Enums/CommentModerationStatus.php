<?php

namespace App\Enums;

enum CommentModerationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Hidden = 'hidden';
    case Deleted = 'deleted';
}
