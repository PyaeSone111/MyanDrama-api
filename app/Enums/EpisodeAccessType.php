<?php

namespace App\Enums;

enum EpisodeAccessType: string
{
    case Inherit = 'inherit';
    case Free = 'free';
    case Premium = 'premium';
}
