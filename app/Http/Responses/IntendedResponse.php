<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Continues to the page the visitor first asked for. */
final class IntendedResponse
{
    /** Addresses that answer with a file, which the browser has to open itself. */
    private const FILES = ['account.export.download', 'account.avatar', 'passport.client.logo'];

    public static function to(string $default): Response
    {
        $redirect = redirect()->intended($default);

        return self::isFile($redirect->getTargetUrl()) ? Inertia::location($redirect) : $redirect;
    }

    /** For a new account: it starts at $default whatever page it asked for before, unless an app waits for it. */
    public static function toAppOr(string $default): Response
    {
        $intended = session()->pull('url.intended');
        $appWaits = is_string($intended) && self::route($intended)?->named('passport.authorizations.authorize');

        return redirect()->to($appWaits ? $intended : $default);
    }

    public static function asksForPassword(string $address): bool
    {
        return in_array('password.confirm', self::route($address)?->gatherMiddleware() ?? [], true);
    }

    private static function isFile(string $address): bool
    {
        return self::route($address)?->named(...self::FILES) ?? false;
    }

    private static function route(string $address): ?RoutingRoute
    {
        try {
            return Route::getRoutes()->match(Request::create($address));
        } catch (HttpExceptionInterface) {
            return null;
        }
    }
}
