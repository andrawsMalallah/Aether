<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Testing\TestResponse;
use Pest\Browser\Api\AwaitableWebpage;
use PHPUnit\Framework\Assert;

/**
 * The decoded page a browser would receive, from a first load or an Inertia visit.
 *
 * @return array<string, mixed>
 */
function inertiaPage(TestResponse $response): array
{
    if ($response->headers->has('X-Inertia')) {
        return $response->json();
    }

    $response->assertViewHas('page');

    return json_decode(json_encode($response->viewData('page')), true);
}

/** @return array<string, mixed> */
function inertiaProps(TestResponse $response): array
{
    return inertiaPage($response)['props'];
}

/** @return array<string, string> */
function inertiaHeaders(?string $version = null): array
{
    return [
        'Accept' => 'text/html, application/xhtml+xml',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version ?? (string) app(HandleInertiaRequests::class)->version(request()),
    ];
}

/**
 * Every key and value of the page as plain text. Searching the raw response instead would miss
 * values that JSON escapes, so a "secret is absent" check could pass while the secret is there.
 */
function inertiaText(TestResponse $response): string
{
    $page = inertiaPage($response);
    $text = [];
    $data = ['props' => $page['props'], 'flash' => $page['flash'] ?? []];
    array_walk_recursive($data, function (mixed $value) use (&$text): void {
        $text[] = is_bool($value) ? '' : (string) $value;
    });
    $collectKeys = function (array $values) use (&$collectKeys, &$text): void {
        foreach ($values as $key => $value) {
            $text[] = (string) $key;
            if (is_array($value)) {
                $collectKeys($value);
            }
        }
    };
    $collectKeys($data);

    return implode("\n", $text);
}

function assertPageHas(TestResponse $response, string ...$values): void
{
    $text = inertiaText($response);
    foreach ($values as $value) {
        Assert::assertStringContainsString($value, $text);
    }
}

function assertPageLacks(TestResponse $response, string ...$values): void
{
    $text = inertiaText($response);
    foreach ($values as $value) {
        Assert::assertNotSame('', $value, 'An empty value cannot be searched for.');
        Assert::assertStringNotContainsString($value, $text);
    }
}

/** What the browser's history holds for the current page. It is encrypted, so it must be decrypted to be searched. */
function savedPage(AwaitableWebpage $page): string
{
    return $page->script(<<<'JS'
        (async () => {
            const stored = new Uint8Array(history.state.page);
            const rawKey = new Uint8Array(JSON.parse(sessionStorage.getItem('historyKey')));
            const key = await crypto.subtle.importKey('raw', rawKey, 'AES-GCM', false, ['decrypt']);
            const page = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: stored.subarray(0, 12) }, key, stored.subarray(12));
            return new TextDecoder().decode(page);
        })()
        JS);
}
