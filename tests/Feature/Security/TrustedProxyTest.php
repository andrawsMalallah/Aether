<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::get('/proxy-probe', fn (Request $request): array => [
        'secure' => $request->isSecure(), 'ip' => $request->ip(), 'host' => $request->getHost(),
        'asset' => asset('build/app.js'), 'page' => url('/login'),
    ]);
});

/** What a hosting proxy sends after it has ended HTTPS. The visitor's own claims come first in the list. */
function forwardedHeaders(array $extra = []): array
{
    return ['X-Forwarded-For' => '198.51.100.9, 203.0.113.7', 'X-Forwarded-Proto' => 'https', ...$extra];
}

it('sees the visitor and HTTPS through the trusted hosting proxy', function (): void {
    config(['trustedproxy.proxies' => '*']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->get('http://aether.example/proxy-probe', forwardedHeaders())
        ->assertExactJson([
            'secure' => true, 'ip' => '203.0.113.7', 'host' => 'aether.example',
            'asset' => 'https://aether.example/build/app.js', 'page' => 'https://aether.example/login',
        ]);
});

it('ignores forwarded headers when no proxy is configured or the caller is not one', function (?string $proxies): void {
    config(['trustedproxy.proxies' => $proxies]);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.44'])
        ->get('http://aether.example/proxy-probe', forwardedHeaders())
        ->assertJson(['secure' => false, 'ip' => '192.0.2.44']);
})->with(['none configured' => [null], 'another address' => ['10.0.0.0/8']]);

it('never lets forwarded headers change the host, port or path of its addresses', function (): void {
    config(['trustedproxy.proxies' => '*']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->get('http://aether.example/proxy-probe', forwardedHeaders([
            'X-Forwarded-Host' => 'attacker.example', 'X-Forwarded-Port' => '8443', 'X-Forwarded-Prefix' => '/attacker',
            'Forwarded' => 'for=192.0.2.1;host=attacker.example',
        ]))
        ->assertJson(['host' => 'aether.example', 'page' => 'https://aether.example/login', 'ip' => '203.0.113.7']);
});

it('accepts an emailed HTTPS verification link behind the proxy', function (): void {
    config(['trustedproxy.proxies' => '*']);
    $user = User::factory()->unverified()->create();
    // Emails are written by the queue worker, which builds links from APP_URL.
    URL::setRequest(Request::create('https://aether.example'));
    $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->get(str_replace('https://', 'http://', $link), forwardedHeaders())->assertRedirect();
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('limits each visitor behind the proxy separately', function (): void {
    config(['trustedproxy.proxies' => '*']);
    Route::get('/limited-probe', fn (): string => 'ok')->middleware('throttle:1,1');
    $visit = fn (string $visitor) => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->get('/limited-probe', ['X-Forwarded-For' => $visitor]);

    $visit('203.0.113.7')->assertOk();
    $visit('203.0.113.7')->assertTooManyRequests();
    $visit('203.0.113.8')->assertOk();
});

it('asks browsers to stay on HTTPS only in production and only over HTTPS', function (string $environment, bool $secure, bool $sent): void {
    config(['trustedproxy.proxies' => '*', 'app.hsts_max_age' => 86400]);
    $this->app->instance('env', $environment);

    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->get('http://aether.example/proxy-probe', ['X-Forwarded-Proto' => $secure ? 'https' : 'http']);

    $sent ? $response->assertHeader('Strict-Transport-Security', 'max-age=86400') : $response->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'production over HTTPS' => ['production', true, true],
    'production over HTTP' => ['production', false, false],
    'local over HTTPS' => ['local', true, false],
]);
