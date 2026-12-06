<?php

namespace App\Support;

use Carbon\CarbonInterface;

class CalendarMonths
{
    public static function add(CarbonInterface $date, int $months): CarbonInterface
    {
        return $date->copy()->utc()->addMonthsNoOverflow($months);
    }
}
