<?php

namespace App\Rules;

use App\Models\OAuthClient;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Normalizer;

/** Keeps other people's apps from looking like a part of Aether itself. */
class UnreservedApplicationName implements ValidationRule
{
    /** A name an app already has stays allowed, so its owner can still change the other settings. */
    public function __construct(private ?string $currentName = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === $this->currentName || Gate::allows('administerAny', OAuthClient::class)) {
            return;
        }

        // Accents, wide letters, look-alikes from other alphabets, spaces and signs would all hide it from a plain search.
        $plainLetters = Str::ascii(Normalizer::normalize($value, Normalizer::FORM_KC) ?: $value);
        if (str_contains(preg_replace('/[^a-z]/', '', strtolower($plainLetters)) ?? '', 'aether')) {
            $fail('Choose a name without “Aether”. Only Aether itself uses it.');
        }
    }
}
