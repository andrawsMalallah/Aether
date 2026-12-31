<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class WebApplicationUrl implements ValidationRule
{
    /** The person's own computer by number. The name "localhost" can be pointed elsewhere, so installed apps cannot use it. */
    public const LOCAL_ADDRESSES = ['127.0.0.1', '[::1]'];

    /** For apps that a developer still runs on their own computer. */
    public const LOCAL_HOSTS = ['localhost', ...self::LOCAL_ADDRESSES];

    /** @param list<string> $httpHosts where http:// is allowed too */
    public function __construct(private array $httpHosts = []) {}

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

        if (isset($parts['user']) || isset($parts['pass'])) {
            $fail('Remove the user name and password from this address.');
        } elseif (isset($parts['fragment'])) {
            $fail('Remove the # and everything after it.');
        } elseif ($scheme !== 'https' && ! ($scheme === 'http' && in_array($host, $this->httpHosts, true))) {
            $fail(match (true) {
                $scheme !== 'http' => 'Start the address with https://. Other kinds of links are not supported.',
                $this->httpHosts === [] => 'Use https:// instead of http://.',
                in_array('localhost', $this->httpHosts, true) => 'Use https://. Plain http:// works only for localhost.',
                $host === 'localhost' => 'Write 127.0.0.1 instead of localhost.',
                default => 'Use https://. Plain http:// works only for 127.0.0.1.',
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
