<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Middleware;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    private const CURRENT_PAGE_HEADER = 'X-Aether-Page';

    /** Notifications list every message, not only the first one for each field. */
    protected $withAllErrors = true;

    public function handle(Request $request, Closure $next): Response
    {
        $this->rememberCurrentPage($request);
        $carriesStatus = $this->carryStatus($request);
        $response = parent::handle($request, $next);

        if ($this->isInertiaResponse($response)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        } elseif ($carriesStatus && ! $response->isRedirect()) {
            // The message belongs to this answer, so a later page must not show it.
            Inertia::forgetFlashed('status');
        }

        return $response;
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => fn (): array => ['user' => $this->sharedUser($request)],
            'operatorEmail' => fn (): ?string => config('app.contact_email') ?: null,
        ];
    }

    /** The page the browser is showing. Always on this host: a path, never a complete address. */
    public static function currentPage(Request $request): ?string
    {
        $path = $request->header(self::CURRENT_PAGE_HEADER);

        // Browsers read "//host" and "/\host" as another site.
        return $request->inertia() && is_string($path) && preg_match('#^/(?![/\\\\])#', $path) === 1 ? $path : null;
    }

    /**
     * Refused forms and back() return to the session's previous page. Laravel records only full page
     * loads there and Aether sends no Referer, so the browser names the page it is showing.
     */
    private function rememberCurrentPage(Request $request): void
    {
        $path = self::currentPage($request);

        if ($path !== null && $request->hasSession()) {
            $request->session()->setPreviousUrl($request->getSchemeAndHttpHost().$path);
        }
    }

    /**
     * Controllers and Fortify report results with the "status" session key. Inertia flash data
     * reaches the page once and, unlike a prop, is never saved in the browser's history.
     */
    private function carryStatus(Request $request): bool
    {
        $status = $request->hasSession() ? $request->session()->get('status') : null;
        if (! is_string($status) || $status === '') {
            return false;
        }

        Inertia::flash('status', $status === 'verification-link-sent'
            ? 'A new verification link has been sent to your email address.' : $status);

        return true;
    }

    /** @return array{name: string, avatarUrl: string|null, canAccessAdministration: bool}|null */
    private function sharedUser(Request $request): ?array
    {
        $user = $request->user();

        return $user instanceof User
            ? ['name' => $user->name, 'avatarUrl' => $user->avatarUrl(), 'canAccessAdministration' => $user->canAccessAdministration()] : null;
    }

    /** A page, its data, or the answer that sends the browser to a full page load. */
    private function isInertiaResponse(Response $response): bool
    {
        return $response->headers->has(Header::INERTIA) || $response->headers->has(Header::LOCATION)
            || ($response instanceof HttpResponse && $response->getOriginalContent() instanceof View
                && $response->getOriginalContent()->name() === $this->rootView);
    }
}
