<?php

namespace App\Enums;

/** Changes to a registered app that its owner is told about by email. */
enum ApplicationChange: string
{
    case SecretReplaced = 'secret_replaced';
    case SecretStopped = 'secret_stopped';
    case ReturnAddressesChanged = 'return_addresses_changed';
    case Verified = 'verified';
    case VerificationRemoved = 'verification_removed';
    case VerificationLost = 'verification_lost';
    case FirstPartyAdded = 'first_party_added';
    case FirstPartyRemoved = 'first_party_removed';
    case FirstPartyLost = 'first_party_lost';
    case FirstPartySuspended = 'first_party_suspended';
    case Suspended = 'suspended';
    case Restored = 'restored';
    case Deleted = 'deleted';
    case DeletedByAdministrator = 'deleted_by_administrator';
    case Undeleted = 'undeleted';
    case UndeletedByAdministrator = 'undeleted_by_administrator';

    /** Done by an administrator, so the owner can only ask about it. */
    public function byAdministrator(): bool
    {
        return in_array($this, [self::Verified, self::VerificationRemoved, self::FirstPartyAdded, self::FirstPartyRemoved, self::FirstPartySuspended,
            self::Suspended, self::Restored, self::DeletedByAdministrator, self::UndeletedByAdministrator], true);
    }

    /** A deleted app has no page of its own for its owner. */
    public function closesPage(): bool
    {
        return in_array($this, [self::Deleted, self::DeletedByAdministrator], true);
    }

    public function subject(): string
    {
        return match ($this) {
            self::SecretReplaced, self::SecretStopped => 'Your app has a new client secret',
            self::ReturnAddressesChanged => 'The return addresses of your app were changed',
            self::Verified => 'Your app is now verified',
            self::VerificationRemoved, self::VerificationLost => 'Your app is no longer verified',
            self::FirstPartyAdded => 'Your app is now a first-party app',
            self::FirstPartyRemoved, self::FirstPartyLost => 'Your app is no longer a first-party app',
            self::FirstPartySuspended => 'Your first-party app was suspended',
            self::Suspended => 'Your app was suspended',
            self::Restored => 'Your app was restored',
            self::Deleted, self::DeletedByAdministrator => 'Your app was deleted',
            self::Undeleted, self::UndeletedByAdministrator => 'Your deleted app was restored',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SecretReplaced => 'A new client secret was made for your app in Aether. The old one keeps working for 24 hours, so give your app the new one before then.',
            self::SecretStopped => 'A new client secret was made for your app in Aether, because someone else may know the old one. The old one and all current tokens stopped working at once.',
            self::ReturnAddressesChanged => 'The addresses where people return to your app after signing in with Aether were changed.',
            self::Verified => 'An administrator checked your app. People now see its name and logo when they sign in. A new name, logo, privacy policy link or return address has to be checked again.',
            self::VerificationRemoved => 'An administrator removed the verification of your app. It still works, but people see its web address instead of its name and logo.',
            self::VerificationLost => 'The name, logo, privacy policy link or return addresses of your app changed, so it has to be checked again. It still works, but until then people see its web address instead of its name and logo.',
            self::FirstPartyAdded => 'An administrator made your app a first-party app. People sign in to it without being asked to allow it. This ends when a return address changes, a permission is added or the app is suspended.',
            self::FirstPartyRemoved => 'An administrator removed the first-party mark from your app. It still works, but people are asked to allow it before they sign in.',
            self::FirstPartyLost => 'A return address of your app changed or a permission was added, so the app lost its first-party mark. It still works, but people are asked to allow it before they sign in. Only an administrator can give the mark back.',
            self::FirstPartySuspended => 'An administrator suspended your app, so nobody can sign in through it. It also lost its first-party mark. If the app is restored, only an administrator can give the mark back.',
            self::Suspended => 'An administrator suspended your app, so nobody can use it, and its current tokens stopped working. You can still see its settings.',
            self::Restored => 'An administrator restored your app. It is back in Testing, so it has to go Live again before everyone can use it. Its client ID, and its client secret if it has one, are the same as before.',
            self::Deleted => 'Your app was deleted from Aether, so nobody can use it any more. You can restore it under My apps for 30 days. After that it is gone for good.',
            self::DeletedByAdministrator => 'An administrator deleted your app, so nobody can use it any more. Only an administrator can restore it, for 30 days. After that it is gone for good.',
            self::Undeleted => 'Your deleted app was restored. It is back in Testing, or still suspended if it was suspended before. If it uses a client secret, the old one no longer works and a new one was shown in Aether.',
            self::UndeletedByAdministrator => 'An administrator restored your deleted app. It is back in Testing, or still suspended if it was suspended before. If it uses a client secret, the old one no longer works: get a new one on the page of the app.',
        };
    }
}
