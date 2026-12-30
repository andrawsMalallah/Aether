<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sunday 03:20 UTC. After a missed week, run it by hand or leave it to the next one.
Schedule::command('cleanup:run')->weeklyOn(0, '3:20')->onOneServer()->withoutOverlapping();
