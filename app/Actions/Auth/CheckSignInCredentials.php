<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\SuspendedAccount;
use Illuminate\Auth\Events\Failed;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

/**
 * Fortify's password check, which every sign-in passes first. A suspended account stops right after it:
 * only someone with the right password learns about the suspension.
 */
class CheckSignInCredentials extends RedirectIfTwoFactorAuthenticatable
{
    /** @return User */
    protected function validateCredentials($request)
    {
        /** @var User $user */
        $user = parent::validateCredentials($request);
        if ($user->suspended_at !== null) {
            event(new Failed('web', $user, []));

            throw ValidationException::withMessages(['email' => SuspendedAccount::message()]);
        }

        return $user;
    }
}
