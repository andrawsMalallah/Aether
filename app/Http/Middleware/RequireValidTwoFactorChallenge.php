<?php

namespace App\Http\Middleware;

use App\Services\Authentication\TwoFactorChallenge;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ends a half-finished two-factor sign-in that is too old, or that began with a password changed since. */
class RequireValidTwoFactorChallenge
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        // Without a challenge Fortify itself sends the visitor back to the sign-in page.
        if ($session->has('login.id') && ! TwoFactorChallenge::isValid($session)) {
            $session->forget('login');

            return to_route('login')->with('status', 'This sign-in is no longer valid. Enter your password again.')
                ->header('Cache-Control', 'no-store, private');
        }

        return $next($request);
    }
}
