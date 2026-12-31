<?php

namespace App\Support;

use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Throwable;

/** Fixed wording for error pages: never an exception message or request details. */
final class ErrorWording
{
    /**
     * @param  array<string, mixed>  $headers  of the answer, which say how long a rate limit lasts
     * @return array{heading: string, description: string}
     */
    public static function for(int $status, array $headers = [], ?Throwable $failure = null): array
    {
        [$heading, $description] = match (true) {
            // Emailed links are signed and expire. The person may use the account, just not this link.
            $failure instanceof InvalidSignatureException => ['This link no longer works', 'It has expired or was already replaced. Ask Aether to send you a new one.'],
            $status === 401 => ['Sign in needed', 'Sign in to continue.'],
            $status === 403 => ['Not allowed', 'You do not have permission to view this page.'],
            $status === 404 => ['Page not found', 'We could not find this page. Check the address and try again.'],
            $status === 419 => ['Page expired', 'This page has expired. Reload it and try again.'],
            $status === 429 => ['Too many requests', 'Too many requests. '.self::whenToRetry($headers['Retry-After'] ?? null)],
            $status >= 500 => ['Something went wrong', 'Aether cannot complete this request right now. Try again later.'],
            default => ['Request not accepted', 'Aether could not accept this request. Check it and try again.'],
        };

        return ['heading' => $heading, 'description' => $description];
    }

    /** Some limits last an hour, so "a moment" would send people back far too early. */
    private static function whenToRetry(mixed $seconds): string
    {
        if (! is_numeric($seconds)) {
            return 'Wait a moment and try again.';
        }

        $minutes = (int) ceil((int) $seconds / 60);

        return match (true) {
            (int) $seconds < 60 => 'Try again in less than a minute.',
            $minutes === 1 => 'Try again in 1 minute.',
            $minutes < 60 => "Try again in {$minutes} minutes.",
            default => 'Try again in an hour.',
        };
    }
}
