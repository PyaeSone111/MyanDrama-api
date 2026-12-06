<?php

namespace App\Enums;

enum ReleaseStatus: string
{
    case Upcoming = 'upcoming';
    case Ongoing = 'ongoing';
    case Completed = 'completed';
}
