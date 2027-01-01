<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Authentication\TwoFactorProof;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Asks an administrator for a code in a session that began without one, for example by "Keep me signed in". */
class RequireTwoFactorProof
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->canAccessAdministration() || TwoFactorProof::exists($request->session(), $user)) {
            return $next($request);
        }
        abort_if($request->expectsJson(), 403);

        return redirect()->guest(route('account.two-factor.check'))->header('Cache-Control', 'private, no-store');
    }
}
