<?php

namespace App\Support;

final class ReturnAddress
{
    /**
     * An app's address with an answer for the app added to it. The address may have a query of its own.
     *
     * @param  array<string, string|null>  $answer  null leaves a value out
     */
    public static function with(string $address, array $answer): string
    {
        $query = http_build_query($answer);

        return $query === '' ? $address : $address.(str_contains($address, '?') ? '&' : '?').$query;
    }
}
