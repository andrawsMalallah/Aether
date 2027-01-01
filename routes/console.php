<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Sunday 03:20 UTC. Run inside the scheduler: as a scheduled command its error output would be lost.
Schedule::call(fn (): bool => Artisan::call('cleanup:run') === 0)
    ->name('cleanup:run')->weeklyOn(0, '3:20')->onOneServer()->withoutOverlapping();
