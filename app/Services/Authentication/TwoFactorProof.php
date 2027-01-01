<?php

namespace App\Services\Authentication;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/** A code was given in this very session; one restored by "Keep me signed in" has no such proof. */
final class TwoFactorProof
{
    public const SESSION_KEY = 'two_factor.passed_by';

    public static function record(Session $session, User $user): void
    {
        $session->put(self::SESSION_KEY, $user->id);
    }

    public static function exists(Session $session, User $user): bool
    {
        return $session->get(self::SESSION_KEY) === $user->id;
    }
}
