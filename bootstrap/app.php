<?php

use App\Exceptions\Handler;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\SecurityContactController;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\HandleBrowserAppCors;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireFinishedSetup;
use App\Http\Middleware\RestrictDeletingAccount;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SerializeAccountIdentityChanges;
use App\Support\Diagnostics\SafeLogManager;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use League\OAuth2\Server\Exception\OAuthServerException;

$application = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::group([], base_path('routes/oauth.php'));
            // Only says the process answers. Laravel's own page for this asks outside sites for its styles.
            Route::get('/up', fn () => response('OK')->header('Content-Type', 'text/plain; charset=UTF-8'))->name('liveness');
            // Public operational probe: no session, user/resource data or authentication dependency.
            Route::get('/ready', ReadinessController::class)->name('readiness');
            Route::get('/.well-known/security.txt', SecurityContactController::class)->name('security-contact');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Wrap early responses as well as routed pages, including CORS preflights.
        $middleware->prepend([AssignRequestId::class, SecurityHeaders::class]);
        // The host asks whether the process is alive, also while the site is closed for maintenance.
        $middleware->preventRequestsDuringMaintenance(except: ['/up']);
        // See config/trustedproxy.php. Only address and HTTPS: a forged host would end up in links.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        // Registered Browser applications may also call the protocol endpoints from their own web address.
        $middleware->replace(HandleCors::class, HandleBrowserAppCors::class);
        $middleware->appendToGroup('web', [
            // Before these two, so it also adapts their redirects and errors.
            HandleInertiaRequests::class,
            SerializeAccountIdentityChanges::class,
            RestrictDeletingAccount::class,
            RequireFinishedSetup::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // One-time credentials must never be retained as old form input.
        $exceptions->dontFlash(['code', 'recovery_code', 'client_secret', 'code_verifier', 'refresh_token', 'access_token', 'id_token', 'token', 'auth_token']);
        $exceptions->dontReport([OAuthServerException::class]);
        // Apps call the token endpoints themselves and read every answer as JSON, whatever they ask for.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'oauth/token', 'oauth/revoke', 'oauth/introspect', 'oauth/userinfo') || $request->expectsJson(),
        );
    })->create();

// Install before kernel bootstrapping so provider/configuration failures use safe diagnostics too.
$application->singleton('log', fn (Application $application): SafeLogManager => new SafeLogManager($application));
$application->singleton(ExceptionHandler::class, Handler::class);

return $application;
