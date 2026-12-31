<?php

namespace App\Enums;

/** Changes to a registered app that its owner is told about by email. */
enum ApplicationChange: string
{
    case SecretReplaced = 'secret_replaced';
    case ReturnAddressesChanged = 'return_addresses_changed';

    public function subject(): string
    {
        return match ($this) {
            self::SecretReplaced => 'Your app has a new client secret',
            self::ReturnAddressesChanged => 'The return addresses of your app were changed',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SecretReplaced => 'A new client secret was made for your app in Aether. The old one no longer works.',
            self::ReturnAddressesChanged => 'The addresses where people return to your app after signing in with Aether were changed.',
        };
    }
}
