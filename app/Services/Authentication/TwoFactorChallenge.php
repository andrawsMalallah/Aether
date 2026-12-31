<?php

namespace App\Services\Authentication;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;

/**
 * The time between a right password and the two-factor code. Fortify never ends it by itself, so Aether
 * keeps when it began and which password was given.
 */
final class TwoFactorChallenge
{
    private const MINUTES = 10;

    public static function begin(Session $session, User $user): void
    {
        $session->put('login.challenge', ['time' => now()->timestamp, 'password' => self::fingerprint($user)]);
    }

    public static function isValid(Session $session): bool
    {
        $challenge = $session->get('login.challenge');
        $user = User::find($session->get('login.id'));

        return $user !== null && $user->suspended_at === null && is_array($challenge)
            && is_int($challenge['time'] ?? null) && $challenge['time'] > now()->subMinutes(self::MINUTES)->timestamp
            && is_string($challenge['password'] ?? null) && hash_equals(self::fingerprint($user), $challenge['password']);
    }

    /** What Laravel itself keeps in a cookie to notice a changed password; the hash cannot be read from it. */
    private static function fingerprint(User $user): string
    {
        return Auth::guard('web')->hashPasswordForCookie($user->password);
    }
}
