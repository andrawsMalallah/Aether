<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class WebApplicationUrl implements ValidationRule
{
    public function __construct(private bool $allowLoopbackHttp = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)
            || preg_match('/\s/', $value) || str_contains(rawurldecode($value), '*')) {
            $fail($this->whyUnreadable($value));

            return;
        }

        $parts = parse_url($value);
        $host = strtolower($parts['host'] ?? '');
        $scheme = strtolower($parts['scheme'] ?? '');
        $loopback = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);

        if (isset($parts['user']) || isset($parts['pass'])) {
            $fail('Remove the user name and password from this address.');
        } elseif (isset($parts['fragment'])) {
            $fail('Remove the # and everything after it.');
        } elseif ($scheme !== 'https' && ! ($this->allowLoopbackHttp && $scheme === 'http' && $loopback)) {
            $fail(match (true) {
                $scheme !== 'http' => 'Start the address with https://. Other kinds of links are not supported.',
                $this->allowLoopbackHttp => 'Use https://. Plain http:// works only for localhost.',
                default => 'Use https:// instead of http://.',
            });
        }
    }

    /** Only chooses the words. What is refused is decided by the condition in validate(). */
    private function whyUnreadable(mixed $value): string
    {
        $example = 'Enter a complete address, such as https://example.com.';

        if (! is_string($value)) {
            return $example;
        }

        return match (true) {
            str_contains(rawurldecode($value), '*') => 'Wildcards (*) are not allowed. Write the full address.',
            preg_match('/\s/', $value) === 1 => 'Remove the spaces from this address.',
            // Such as "com.example.app:/callback" or "ftp://…". A port ("localhost:3000") is not a scheme.
            preg_match('#^(?!https?:)[a-z][a-z0-9+.\-]*:/#i', $value) === 1 => 'Start the address with https://. Other kinds of links are not supported.',
            preg_match('#^https?://#i', $value) !== 1 => 'Start the address with https://.',
            preg_match('/[^\x00-\x7F]/', $value) === 1 => 'This address has non-English characters. Use its encoded form, as copied from the address bar of your browser.',
            str_contains((string) parse_url($value, PHP_URL_HOST), '_') => 'A domain name cannot contain an underscore (_).',
            default => $example,
        };
    }
}
