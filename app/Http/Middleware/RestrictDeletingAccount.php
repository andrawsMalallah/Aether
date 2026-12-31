<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccountDeletionAccess;
use App\Support\SuspendedAccount;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Keeps the pages closed to an account that is suspended or closing for deletion. */
class RestrictDeletingAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }
        // Re-read instead of trusting a user loaded before a concurrent deletion request or suspension.
        $user = $user->fresh();
        if ($user?->accountAvailable()) {
            return $next($request);
        }
        if ($request->routeIs('logout', 'passport.logout', 'passport.logout.confirm')) {
            return $next($request);
        }
        $suspended = $user?->suspended_at !== null;
        if ($user && ! $suspended && app(AccountDeletionAccess::class)->recentlyAuthenticated($request, $user)) {
            if ($request->routeIs('account.deletion.pending', 'account.deletion.cancel')) {
                return $next($request)->header('Cache-Control', 'no-store, private');
            }

            return to_route('account.deletion.pending')->header('Cache-Control', 'no-store, private');
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', $suspended ? SuspendedAccount::message() : 'Sign in again to review your account deletion request.')
            ->header('Cache-Control', 'no-store, private');
    }
}
