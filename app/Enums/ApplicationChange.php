<?php

namespace App\Enums;

/** Changes to a registered app that its owner is told about by email. */
enum ApplicationChange: string
{
    case SecretReplaced = 'secret_replaced';
    case ReturnAddressesChanged = 'return_addresses_changed';
    case FirstPartyAdded = 'first_party_added';
    case FirstPartyRemoved = 'first_party_removed';
    case FirstPartyLost = 'first_party_lost';
    case FirstPartySuspended = 'first_party_suspended';

    /** Done by an administrator, so the owner can only ask about it. */
    public function byAdministrator(): bool
    {
        return in_array($this, [self::FirstPartyAdded, self::FirstPartyRemoved, self::FirstPartySuspended], true);
    }

    public function subject(): string
    {
        return match ($this) {
            self::SecretReplaced => 'Your app has a new client secret',
            self::ReturnAddressesChanged => 'The return addresses of your app were changed',
            self::FirstPartyAdded => 'Your app is now a first-party app',
            self::FirstPartyRemoved, self::FirstPartyLost => 'Your app is no longer a first-party app',
            self::FirstPartySuspended => 'Your first-party app was suspended',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SecretReplaced => 'A new client secret was made for your app in Aether. The old one no longer works.',
            self::ReturnAddressesChanged => 'The addresses where people return to your app after signing in with Aether were changed.',
            self::FirstPartyAdded => 'An administrator made your app a first-party app. People sign in to it without being asked to allow it. This ends when a return address changes, a permission is added or the app is suspended.',
            self::FirstPartyRemoved => 'An administrator removed the first-party mark from your app. It still works, but people are asked to allow it before they sign in.',
            self::FirstPartyLost => 'A return address of your app changed or a permission was added, so the app lost its first-party mark. It still works, but people are asked to allow it before they sign in. Only an administrator can give the mark back.',
            self::FirstPartySuspended => 'An administrator suspended your app, so nobody can sign in through it. It also lost its first-party mark. If the app is restored, only an administrator can give the mark back.',
        };
    }
}
