<?php

namespace App\Listeners;

use App\Enums\AccountChange;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Support\FriendlyDate;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

class SendTwoFactorNotice
{
    public function handle(TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled|RecoveryCodesGenerated|RecoveryCodeReplaced $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $change = match (true) {
            $event instanceof TwoFactorAuthenticationConfirmed => AccountChange::TwoFactorEnabled,
            $event instanceof RecoveryCodesGenerated => AccountChange::RecoveryCodesReplaced,
            // Fortify replaces a recovery code once it has been used.
            $event instanceof RecoveryCodeReplaced => AccountChange::RecoveryCodeUsed,
            // Cancelling an unfinished setup turns nothing off.
            ($event->user->getPrevious()['two_factor_confirmed_at'] ?? null) !== null => AccountChange::TwoFactorDisabled,
            default => null,
        };
        if ($change !== null) {
            $event->user->notify(new AccountSecurityChanged($change, FriendlyDate::inUtc(now())));
        }
    }
}
