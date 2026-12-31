<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Sunday 03:20 UTC. After a missed week, run it by hand or leave it to the next one.
// It runs inside the scheduler: Laravel throws away what a scheduled command prints, and with it the errors it logs.
Schedule::call(fn (): bool => Artisan::call('cleanup:run') === 0)
    ->name('cleanup:run')->weeklyOn(0, '3:20')->onOneServer()->withoutOverlapping();
