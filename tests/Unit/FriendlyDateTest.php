<?php

use App\Support\FriendlyDate;
use Carbon\Carbon;

it('writes a date in words, in UTC, without changing the original', function (): void {
    $date = Carbon::parse('2026-10-18 14:05:59', 'Asia/Riyadh');

    expect(FriendlyDate::inUtc($date))->toBe('18 October 2026 at 11:05 UTC')
        ->and($date->format('H:i e'))->toBe('14:05 Asia/Riyadh');
});
