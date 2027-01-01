<?php

namespace App\Http\Middleware;

use App\Services\OAuth\BrowserAppOrigins;
use Closure;
use Fruitcake\Cors\CorsService;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Middleware\HandleCors;

/** CORS for the origins of registered Browser apps. No cookies, so an origin gains nobody's sign-in. */
class HandleBrowserAppCors extends HandleCors
{
    public function __construct(Container $container, CorsService $cors, private BrowserAppOrigins $browserAppOrigins)
    {
        parent::__construct($container, $cors);
    }

    public function handle($request, Closure $next)
    {
        $origin = (string) $request->headers->get('Origin');

        if ($origin === '' || ! $this->hasMatchingPath($request) || ! $this->browserAppOrigins->include($origin)) {
            return parent::handle($request, $next);
        }

        $config = $this->container->make('config');
        $configured = $config->get('cors.allowed_origins_patterns', []);
        // A pattern, not a plain origin: with a single plain origin the library sends it without "Vary: Origin".
        $config->set('cors.allowed_origins_patterns', [...$configured, '#\A'.preg_quote($origin, '#').'\z#']);

        try {
            return parent::handle($request, $next);
        } finally {
            $config->set('cors.allowed_origins_patterns', $configured);
        }
    }
}
