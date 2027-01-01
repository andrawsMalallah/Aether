<?php

namespace App\Actions\Account;

use App\Models\User;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\TwoFactorAuthenticationProvider;

/** Makes the secret for another phone. The old phone keeps working until that one gives a right code. */
class StartTwoFactorReplacement
{
    public function __construct(private readonly TwoFactorAuthenticationProvider $provider) {}

    public function handle(User $user): void
    {
        // As Fortify makes the first secret.
        $secret = $this->provider->generateSecretKey((int) config('fortify-options.two-factor-authentication.secret-length', 16));
        $user->forceFill(['two_factor_replacement_secret' => Fortify::currentEncrypter()->encrypt($secret)])->save();
    }
}
