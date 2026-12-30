<?php

namespace App\Support\Diagnostics;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** The only facts about a request that may appear in a log. Nothing here is free text from the visitor. */
final class SafeRequestContext
{
    /** @return array<string, int|string> */
    public static function describe(?Throwable $exception = null): array
    {
        try {
            $request = app()->bound('request') ? app('request') : null;
            $requestId = $request instanceof Request ? $request->attributes->get(AssignRequestId::ATTRIBUTE) : null;
            // Commands and queued jobs carry a placeholder request, which would only mislead.
            if (! $request instanceof Request || ! is_string($requestId)) {
                return [];
            }
            $route = $request->route();

            return array_filter([
                'request_id' => $requestId,
                'method' => $request->getMethod(),
                // The route's name or pattern, never the address: addresses can hold tokens.
                'route' => $route?->getName() ?? $route?->uri(),
                'user_id' => self::userId(),
                'client_id' => self::clientId($request),
                'status' => $exception === null ? null : self::status($exception),
            ], fn (mixed $value): bool => $value !== null);
        } catch (Throwable) {
            // Writing a log must never replace the failure that is being logged.
            return [];
        }
    }

    private static function userId(): ?int
    {
        // Only a user who is already loaded: looking one up here could fail for the reason being logged.
        $userId = Auth::hasResolvedGuards() && Auth::hasUser() ? Auth::id() : null;

        return is_int($userId) ? $userId : null;
    }

    private static function clientId(Request $request): ?string
    {
        $clientId = $request->input('client_id') ?? $request->getUser();

        return is_string($clientId) && Str::isUuid($clientId) ? $clientId : null;
    }

    private static function status(Throwable $exception): int
    {
        return $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
    }
}
