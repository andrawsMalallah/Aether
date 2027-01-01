<?php

namespace App\Http\Responses;

use App\Http\Middleware\HandleInertiaRequests;
use App\Support\ErrorWording;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Error pages for page loads and in-app visits. No session, account or database needed. */
final class ErrorPage
{
    /** @param array<string, mixed> $headers */
    public static function for(Request $request, int $status, array $headers = [], ?Throwable $failure = null): Response
    {
        return self::render($request, 'Error', ['status' => $status, ...ErrorWording::for($status, $headers, $failure)], $status, $headers);
    }

    /** @param array<string, mixed> $headers */
    public static function forAppSignIn(Request $request, int $status, array $headers = []): Response
    {
        return self::render($request, 'oauth/Error', [], $status, $headers);
    }

    /** @param array<string, mixed> $headers */
    public static function forAdministratorInApp(Request $request, array $headers = []): Response
    {
        return self::render($request, 'oauth/AdministratorAccount', [], 403, $headers);
    }

    /**
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $headers
     */
    private static function render(Request $request, string $component, array $props, int $status, array $headers): Response
    {
        try {
            // Many errors happen before the Inertia middleware runs, so its page version is set here.
            Inertia::version(fn (): ?string => app(HandleInertiaRequests::class)->version($request));
            // Shared data reads the account, which may be the very thing that failed.
            Inertia::flushShared();
            $response = Inertia::render($component, $props)->toResponse($request);
        } catch (Throwable $failure) {
            report($failure);
            ['heading' => $heading, 'description' => $description] = isset($props['heading']) ? $props : ErrorWording::for($status);
            $response = response("{$heading}. {$description}")->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $response->setStatusCode($status);
        // Such as Retry-After on "too many requests".
        $response->headers->add($headers);
        $response->headers->set('Cache-Control', 'no-store, private');
        self::nameFormPage($request, $response);

        // Laravel has already prepared the answer this one replaces, so its content type is still missing.
        return $response->prepare($request);
    }

    /** After a refused form, stay on its page: the form's own address cannot be reloaded. */
    private static function nameFormPage(Request $request, Response $response): void
    {
        $formPage = HandleInertiaRequests::currentPage($request);

        if ($response instanceof JsonResponse && $formPage !== null && ! $request->isMethodSafe()) {
            $page = $response->getData();
            $page->url = $formPage;
            $response->setData($page);
        }
    }
}
