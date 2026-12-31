<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Authentication\TwoFactorProof;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($user?->is_admin && $user->hasVerifiedEmail(), 403);
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return to_route('account.security')->with('status', 'Turn on two-factor authentication to open administration.')
                ->header('Cache-Control', 'private, no-store');
        }
        // Having it turned on is not enough: "Keep me signed in" opens a session without asking for a code.
        if (! TwoFactorProof::exists($request->session(), $user)) {
            return redirect()->guest(route('account.two-factor.check'))->header('Cache-Control', 'private, no-store');
        }

        $response = $next($request);
        // Set on the header bag: a streamed file, such as a person's photo, has no header() method.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
