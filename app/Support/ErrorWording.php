<?php

namespace App\Support;

/** Fixed wording for error pages: never an exception message or request details. */
final class ErrorWording
{
    /** @return array{heading: string, description: string} */
    public static function for(int $status): array
    {
        [$heading, $description] = match ($status) {
            401 => ['Sign in needed', 'Sign in to continue.'],
            403 => ['Not allowed', 'You do not have permission to view this page.'],
            404 => ['Page not found', 'We could not find this page. Check the address and try again.'],
            419 => ['Page expired', 'This page has expired. Reload it and try again.'],
            429 => ['Too many requests', 'Too many requests. Wait a moment and try again.'],
            default => $status >= 500
                ? ['Something went wrong', 'Aether cannot complete this request right now. Try again later.']
                : ['Request not accepted', 'Aether could not accept this request. Check it and try again.'],
        };

        return ['heading' => $heading, 'description' => $description];
    }
}
