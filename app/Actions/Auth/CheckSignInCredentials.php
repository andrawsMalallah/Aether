<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\SuspendedAccount;
use Illuminate\Auth\Events\Failed;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

/** Stops a suspended account, but only after the right password, so nobody else learns of it. */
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
