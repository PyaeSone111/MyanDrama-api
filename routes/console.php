<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:sync-status')->everyFiveMinutes();
Schedule::command('bunny:sync-videos')->everyFiveMinutes();
Schedule::command('analytics:aggregate')->hourly();
Schedule::command('analytics:recalculate-trending')->hourly();
Schedule::command('analytics:purge')->dailyAt('03:15');
