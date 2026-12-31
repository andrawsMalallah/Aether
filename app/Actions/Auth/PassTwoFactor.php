<?php

namespace App\Actions\Auth;

use App\Models\User;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;

/** Checks a two-factor code of someone who is already signed in, by the same rules as at sign-in. */
class PassTwoFactor
{
    public function __construct(private TwoFactorAuthenticationProvider $provider) {}

    // SerializeAccountIdentityChanges holds the user lock, so a recovery code cannot be used twice at once.
    public function handle(User $user, #[\SensitiveParameter] ?string $code, #[\SensitiveParameter] ?string $recoveryCode): bool
    {
        if ($recoveryCode !== null) {
            $passed = collect($user->recoveryCodes())->contains(fn (string $saved): bool => hash_equals($saved, $recoveryCode));
            if ($passed) {
                $user->replaceRecoveryCode($recoveryCode);
            }
        } else {
            $passed = $code !== null && $this->provider->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);
        }

        event($passed ? new ValidTwoFactorAuthenticationCodeProvided($user) : new TwoFactorAuthenticationFailed($user));

        return $passed;
    }
}
