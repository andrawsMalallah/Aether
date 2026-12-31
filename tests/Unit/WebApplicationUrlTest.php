<?php

use App\Rules\WebApplicationUrl;

/** @param list<string> $httpHosts */
function urlProblem(string $url, array $httpHosts = WebApplicationUrl::LOCAL_HOSTS): ?string
{
    $problem = null;
    (new WebApplicationUrl($httpHosts))->validate('address', $url, function (string $message) use (&$problem): void {
        $problem = $message;
    });

    return $problem;
}

it('says what is wrong with an address', function (string $url, string $problem): void {
    expect(urlProblem($url))->toBe($problem);
})->with([
    'wildcard' => ['https://*.example.com/callback', 'Wildcards (*) are not allowed. Write the full address.'],
    'encoded wildcard' => ['https://example.com/%2A', 'Wildcards (*) are not allowed. Write the full address.'],
    'space' => ['https://example.com/call back', 'Remove the spaces from this address.'],
    'no https://' => ['example.com/callback', 'Start the address with https://.'],
    'host and port without https://' => ['localhost:3000/callback', 'Start the address with https://.'],
    'app link' => ['com.example.app:/callback', 'Start the address with https://. Other kinds of links are not supported.'],
    'another scheme' => ['ftp://example.com/callback', 'Start the address with https://. Other kinds of links are not supported.'],
    'underscore in the domain' => ['https://my_app.example.com/callback', 'A domain name cannot contain an underscore (_).'],
    'non-English letters' => ['https://bücher.example/callback', 'This address has non-English characters. Use its encoded form, as copied from the address bar of your browser.'],
    'plain http' => ['http://example.com/callback', 'Use https://. Plain http:// works only for localhost.'],
    'user name' => ['https://user@example.com/callback', 'Remove the user name and password from this address.'],
    'fragment' => ['https://example.com/callback#part', 'Remove the # and everything after it.'],
    'nothing to open' => ['https://', 'Enter a complete address, such as https://example.com.'],
]);

it('asks for https where http on localhost is not allowed either', function (): void {
    expect(urlProblem('http://localhost:3000', []))->toBe('Use https:// instead of http://.');
});

it('wants installed apps to use the number of the computer', function (): void {
    expect(urlProblem('http://127.0.0.1:3000/callback', WebApplicationUrl::LOCAL_ADDRESSES))->toBeNull()
        ->and(urlProblem('http://localhost:3000/callback', WebApplicationUrl::LOCAL_ADDRESSES))->toBe('Write 127.0.0.1 instead of localhost.')
        ->and(urlProblem('http://example.com/callback', WebApplicationUrl::LOCAL_ADDRESSES))->toBe('Use https://. Plain http:// works only for 127.0.0.1.');
});

it('accepts addresses as before', function (string $url): void {
    expect(urlProblem($url))->toBeNull();
})->with(['https://example.com/callback?next=1', 'http://localhost:3000/callback', 'http://127.0.0.1/callback', 'http://[::1]:8000/callback']);
