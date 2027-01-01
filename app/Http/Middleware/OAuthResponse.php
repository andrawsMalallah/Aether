<?php

namespace App\Http\Middleware;

use App\Http\Responses\ErrorPage;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

class OAuthResponse
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->is('oauth/authorize') && ! $request->expectsJson()) {
            // Laravel renders route exceptions inside this middleware; preserve throttle headers only.
            if ($response->getStatusCode() >= 400 && ! $response->headers->has(Header::LOCATION)) {
                $headers = array_intersect_key($response->headers->all(), array_flip(['retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining']));
                $user = $request->user();
                // OAuthClient::acceptsUser() refuses every administrator. They get a page that says what to do.
                $response = $response->getStatusCode() === 403 && $user instanceof User && $user->is_admin
                    ? ErrorPage::forAdministratorInApp($request, $headers)
                    : ErrorPage::forAppSignIn($request, $response->getStatusCode(), $headers);
            }
            $this->leaveForApp($request, $response);
        }
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    /** A background request cannot follow a redirect to the app's own site, so the browser itself opens it. */
    private function leaveForApp(Request $request, Response $response): void
    {
        $target = $response->headers->get('Location');

        if (! $request->headers->has(Header::INERTIA) || $target === null || str_starts_with($target, $request->getSchemeAndHttpHost().'/')) {
            return;
        }

        $response->headers->remove('Location');
        $response->headers->set(Header::LOCATION, $target);
        $response->setContent('')->setStatusCode(Response::HTTP_CONFLICT);
    }
}
