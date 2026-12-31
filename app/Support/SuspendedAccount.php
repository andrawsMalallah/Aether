<?php

namespace App\Support;

final class SuspendedAccount
{
    public static function message(): string
    {
        return 'Your account is suspended. '.self::contact('Contact the Aether operator');
    }

    /** Ends a sentence with the operator's address, when one is set. */
    public static function contact(string $sentence): string
    {
        $address = config('app.contact_email');

        return $sentence.($address ? ' at '.$address : '').'.';
    }
}
