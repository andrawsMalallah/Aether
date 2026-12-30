<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// A Browser app calls Aether from the person's browser, which only hands the answer to the page when
// Aether names its web address. That address comes from the return addresses the app registered.

beforeEach(fn () => config(['cors.allowed_origins' => [], 'cors.allowed_origins_patterns' => []]));

function browserApp(array $redirectAddresses, array $attributes = []): OAuthClient
{
    $client = oauthClientFixture(User::factory()->create(['is_developer' => true]));
    $client->forceFill(['redirect_uris' => $redirectAddresses, ...$attributes])->save();

    return $client;
}

function preflight(string $path, string $origin): array
{
    return ['path' => $path, 'headers' => ['Origin' => $origin, 'Access-Control-Request-Method' => 'POST', 'Access-Control-Request-Headers' => 'authorization,content-type']];
}

it('answers the web address of a registered browser app on every address the app calls', function (OAuthClientStatus $status): void {
    browserApp(['https://notes.example/auth/callback'], ['status' => $status]);

    foreach (['/oauth/token', '/oauth/revoke', '/oauth/userinfo', '/.well-known/openid-configuration', '/.well-known/jwks.json'] as $path) {
        ['headers' => $headers] = preflight($path, 'https://notes.example');
        $this->options($path, [], $headers)->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://notes.example')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    $response = $this->getJson('/.well-known/openid-configuration', ['Origin' => 'https://notes.example'])
        ->assertHeader('Access-Control-Allow-Origin', 'https://notes.example');
    // Without this a cache could hand one app's answer to another.
    expect($response->headers->all('vary'))->toContain('Origin');
})->with([OAuthClientStatus::Testing, OAuthClientStatus::Live]);

it('reads the web address the way a browser writes it', function (string $returnAddress, string $origin): void {
    browserApp([$returnAddress]);

    $this->getJson('/.well-known/jwks.json', ['Origin' => $origin])->assertHeader('Access-Control-Allow-Origin', $origin);
})->with([
    'while building' => ['http://localhost:3000/auth/callback', 'http://localhost:3000'],
    'capital letters' => ['https://Notes.Example/callback', 'https://notes.example'],
    'the usual port written out' => ['https://notes.example:443/callback', 'https://notes.example'],
    'another port' => ['https://notes.example:8443/callback', 'https://notes.example:8443'],
    'IPv6 loopback' => ['http://[::1]:8000/callback', 'http://[::1]:8000'],
]);

it('answers each of an app\'s return addresses, and stops when one is removed', function (): void {
    $client = browserApp(['https://one.example/callback', 'https://two.example/callback']);
    $this->getJson('/.well-known/jwks.json', ['Origin' => 'https://two.example'])->assertHeader('Access-Control-Allow-Origin', 'https://two.example');

    $client->forceFill(['redirect_uris' => ['https://one.example/callback']])->save();

    $this->getJson('/.well-known/jwks.json', ['Origin' => 'https://two.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('does not answer an address that only looks like a registered one', function (string $origin): void {
    browserApp(['https://notes.example/callback']);

    $this->getJson('/.well-known/jwks.json', ['Origin' => $origin])->assertHeaderMissing('Access-Control-Allow-Origin');
})->with([
    'https://notes.example.attacker.test', 'https://attacker-notes.example', 'https://app.notes.example', 'https://otes.example',
    'http://notes.example', 'https://notes.example:8443', 'https://notes.example/', 'https://notes%.example', 'https://%', 'null',
]);

it('answers only browser apps that may be used', function (array $attributes): void {
    browserApp(['https://notes.example/callback'], $attributes);

    $this->getJson('/.well-known/jwks.json', ['Origin' => 'https://notes.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
})->with([
    'a suspended app' => [['status' => OAuthClientStatus::Suspended]],
    'a deleted app' => [['revoked' => true]],
    'a web app, which calls from its server' => [['app_type' => OAuthAppType::Web]],
    'a phone app' => [['app_type' => OAuthAppType::Mobile]],
]);

it('adds nothing to other pages and does not keep one request\'s answer for the next', function (): void {
    browserApp(['https://notes.example/callback']);

    $this->get('/login', ['Origin' => 'https://notes.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
    $this->getJson('/.well-known/jwks.json', ['Origin' => 'https://notes.example'])->assertHeader('Access-Control-Allow-Origin', 'https://notes.example');
    $this->getJson('/.well-known/jwks.json', ['Origin' => 'https://attacker.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
    expect(config('cors.allowed_origins_patterns'))->toBe([]);
});
