<?php

namespace App\Providers;

use App\Http\Responses\ErrorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Inertia\Support\Header;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Explicit routes keep Form Requests and enumeration-safe responses under our control.
        Fortify::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The enforced same-origin CSP uses built assets in every environment.
        // An empty hot-file path ignores dev-server markers without deleting them.
        Vite::useHotFile('');
        Inertia::handleExceptionsUsing(function (ExceptionResponse $failure): ?Response {
            $visit = $failure->request->headers->has(Header::INERTIA);
            $expected = $failure->exception instanceof HttpExceptionInterface;
            // API answers stay JSON, and local debugging keeps Laravel's report for unexpected errors.
            if ($failure->statusCode() < 400 || (! $visit && ($failure->response instanceof JsonResponse
                || (config('app.debug') && $failure->statusCode() === 500 && ! $expected)))) {
                return null;
            }

            return ErrorPage::for($failure->request, $failure->statusCode(), $expected ? $failure->exception->getHeaders() : []);
        });
        Password::defaults(fn (): Password => Password::min(8)->uncompromised());
    }
}
