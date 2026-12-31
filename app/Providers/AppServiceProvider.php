<?php

namespace App\Providers;

use App\Http\Responses\ErrorPage;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Inertia\Support\Header;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Explicit routes keep Form Requests and enumeration-safe responses under our control.
        Fortify::ignoreRoutes();
        // Used only to send email through Brevo. Without limits, a hanging answer would hold up the queue.
        $this->app->bind(HttpClientInterface::class, fn (): HttpClientInterface => HttpClient::create(['timeout' => 10, 'max_duration' => 20]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->useViteDevServerOnlyThroughItsOwnAddress();
        $this->letTheLocalServerReceiveUploads();
        Inertia::handleExceptionsUsing(function (ExceptionResponse $failure): ?Response {
            $visit = $failure->request->headers->has(Header::INERTIA);
            $expected = $failure->exception instanceof HttpExceptionInterface;
            // API answers stay JSON, and local debugging keeps Laravel's report for unexpected errors.
            if ($failure->statusCode() < 400 || (! $visit && ($failure->response instanceof JsonResponse
                || (config('app.debug') && $failure->statusCode() === 500 && ! $expected)))) {
                return null;
            }

            return ErrorPage::for($failure->request, $failure->statusCode(), $expected ? $failure->exception->getHeaders() : [], $failure->exception);
        });
        $this->app->afterResolving('mail.manager', function (MailManager $manager): void {
            $manager->extend('brevo', fn (array $configuration): TransportInterface => (new BrevoTransportFactory(client: $this->app->make(HttpClientInterface::class)))
                ->create(new Dsn('brevo+api', 'default', $configuration['key'])));
        });
        Password::defaults(fn (): Password => Password::min(8)->uncompromised());
    }

    /**
     * The same-origin CSP allows assets from the page's own address only. For hot reload the browser therefore
     * opens the Vite dev server, which forwards pages to Laravel (vite.config.js). A page asked for at any
     * other address, and every page outside local, gets the built assets.
     */
    private function useViteDevServerOnlyThroughItsOwnAddress(): void
    {
        $hotFile = public_path('hot');
        $openedThroughDevServer = $this->app->environment('local') && is_file($hotFile)
            && trim((string) file_get_contents($hotFile)) === $this->app['request']->getSchemeAndHttpHost();

        // An empty path ignores the dev server's marker file without deleting it.
        Vite::useHotFile($openedThroughDevServer ? $hotFile : '');
    }

    /**
     * `php artisan serve` passes only some environment variables to the PHP server it starts. Without TEMP and
     * TMP, PHP on Windows tries to keep uploads in C:\Windows, may not write there, and every upload fails.
     */
    private function letTheLocalServerReceiveUploads(): void
    {
        ServeCommand::$passthroughVariables = array_values(array_unique([...ServeCommand::$passthroughVariables, 'TEMP', 'TMP']));
    }
}
