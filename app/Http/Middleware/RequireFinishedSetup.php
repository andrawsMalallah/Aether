<?php

namespace App\Http\Middleware;

use App\Enums\SetupStep;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sends an account that is not finished to the step it misses. A new page is closed to it unless listed here. */
class RequireFinishedSetup
{
    /** Open at every step. The photo is here because the public pages show it. */
    private const ALWAYS_OPEN = ['logout', 'passport.logout', 'passport.logout.confirm', 'home', 'terms', 'privacy', 'report', 'account.avatar'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // RestrictDeletingAccount decides what an account may open that is suspended or closing.
        $step = $user instanceof User && $user->accountAvailable() ? $user->nextSetupStep() : null;
        if ($step === null || $request->routeIs(...self::ALWAYS_OPEN, ...$this->openFor($step)) || $this->asksSilently($request)) {
            return $next($request);
        }

        return redirect()->guest(route($step->route()));
    }

    /** @return list<string> */
    private function openFor(SetupStep $step): array
    {
        return match ($step) {
            SetupStep::Credentials => ['setup.account', 'setup.account.store'],
            SetupStep::VerifyEmail => ['verification.*', 'account.email.verify'],
            SetupStep::TwoFactor => ['setup.two-factor', 'account.two-factor.*', 'password.confirm', 'password.confirm.store'],
        };
    }

    /** An app that asks without showing anything needs an answer, not a page. AuthorizationController gives it. */
    private function asksSilently(Request $request): bool
    {
        return $request->routeIs('passport.authorizations.authorize') && $request->query('prompt') === 'none';
    }
}
