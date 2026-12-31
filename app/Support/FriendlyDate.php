<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Dates in emails. Pages show the visitor's own time zone instead, see friendlyDate.js. */
final class FriendlyDate
{
    public static function inUtc(CarbonInterface $date): string
    {
        return $date->toImmutable()->utc()->format('j F Y \a\t H:i').' UTC';
    }
}
