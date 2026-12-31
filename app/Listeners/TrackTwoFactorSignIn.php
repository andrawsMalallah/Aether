<?php

namespace App\Listeners;

use App\Services\Authentication\TwoFactorChallenge;
use App\Services\Authentication\TwoFactorProof;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

class TrackTwoFactorSignIn
{
    public function handleChallenge(TwoFactorAuthenticationChallenged $event): void
    {
        if (request()->hasSession()) {
            TwoFactorChallenge::begin(request()->session(), $event->user);
        }
    }

    /** Finishing the setup also takes a right code, so it counts for this session as well. */
    public function handleRightCode(ValidTwoFactorAuthenticationCodeProvided|TwoFactorAuthenticationConfirmed $event): void
    {
        if (request()->hasSession()) {
            TwoFactorProof::record(request()->session(), $event->user);
        }
    }
}
