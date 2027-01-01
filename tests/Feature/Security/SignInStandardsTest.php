<?php

use App\Models\OAuthClient;
use App\Models\User;
use App\Services\OAuth\OidcKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Tests\TestCase;

uses(RefreshDatabase::class);

/** Signs in through the real form, so the session knows when. */
function signInByForm(TestCase $test, User $user): void
{
    $test->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
}

/** @param array<string, mixed> $extra */
function askToSignIn(TestCase $test, OAuthClient $client, array $extra = []): TestResponse
{
    return $test->get(oauthAuthorizeUrl([...oauthParameters($client), ...$extra]));
}

/** @return array<string, string> what the app reads from the address the person comes back to */
function answerToApp(TestResponse $response, string $address = 'https://client.example/callback'): array
{
    $response->assertStatus(302);
    expect($response->headers->get('Location'))->toStartWith($address.'?');
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $answer);

    return $answer;
}

function idTokenFor(TestCase $test, User $user, OAuthClient $client): string
{
    return $test->postJson('/oauth/token', oauthExchange($client, oauthCode($test, $user, $client)))->assertOk()->json('id_token');
}

/** An app without a secret that people install on their computer. */
function desktopApp(): OAuthClient
{
    $client = oauthClientFixture();
    $client->forceFill(['app_type' => 'mobile', 'redirect_uris' => ['http://127.0.0.1/callback', 'https://client.example/callback']])->save();

    return $client;
}

it('asks for the password again when the last sign-in is older than max_age', function (): void {
    $user = User::factory()->create();
    $client = oauthClientFixture();
    // The clock stands still, so that a slow computer does not make the sign-in a second older.
    $this->freezeSecond();
    signInByForm($this, $user);
    $this->travel(5)->minutes();

    askToSignIn($this, $client, ['max_age' => 300])->assertOk();
    askToSignIn($this, $client, ['max_age' => 299, 'prompt' => 'none', 'state' => 'mine'])->assertRedirectContains('error=login_required');
    $this->assertAuthenticatedAs($user);
    askToSignIn($this, $client, ['max_age' => 299])->assertRedirect('/login');
    $this->assertGuest();

    signInByForm($this, $user);
    // Even 0 must let the person through once, however long the way back takes.
    $this->travel(5)->seconds();
    askToSignIn($this, $client, ['max_age' => 0])->assertOk()->assertInertia(fn (Assert $page) => $page->component('oauth/Consent'));
    // The next request is a new question.
    askToSignIn($this, $client, ['max_age' => 0])->assertRedirect('/login');
});

it('does not count a sign-in from long after the question as the answer to it', function (string $parameter, string $value): void {
    $user = User::factory()->create();
    $client = oauthClientFixture();
    askToSignIn($this, $client)->assertRedirect('/login');
    signInByForm($this, $user);
    $this->travel(2)->minutes();
    askToSignIn($this, $client, [$parameter => $value])->assertRedirect('/login');
})->with([['max_age', '60'], ['prompt', 'login'], ['prompt', 'select_account']]);

it('does not take a remembered browser for a sign-in just now', function (): void {
    $user = User::factory()->create();
    $client = oauthClientFixture();
    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => true])->assertRedirect();
    $cookie = Auth::guard('web')->getRecallerName();
    $remembered = collect(app('cookie')->getQueuedCookies())->first(fn ($queued): bool => $queued->getName() === $cookie)?->getValue()
        ?? $user->id.'|'.$user->fresh()->remember_token.'|'.Auth::guard('web')->hashPasswordForCookie($user->password);
    $this->flushSession();
    Auth::forgetGuards();

    $this->withCookie($cookie, $remembered);
    askToSignIn($this, $client)->assertOk();
    expect(session('oidc.remembered'))->toBeTrue();
    askToSignIn($this, $client, ['max_age' => 3600, 'prompt' => 'none'])->assertRedirectContains('error=login_required');
});

it('lets people choose another account', function (): void {
    $client = oauthClientFixture();
    signInByForm($this, User::factory()->create());
    askToSignIn($this, $client, ['prompt' => 'select_account'])->assertRedirect('/login');
    signInByForm($this, $other = User::factory()->create());
    askToSignIn($this, $client, ['prompt' => 'select_account'])->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('oauth/Consent')->where('email', $other->email));
});

it('offers to switch accounts from the consent screen', function (array $extra, string $prompt): void {
    $client = oauthClientFixture();
    signInByForm($this, User::factory()->create());
    $url = askToSignIn($this, $client, $extra)->assertOk()->viewData('page')['props']['switchAccountUrl'];

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    expect($url)->toStartWith('/oauth/authorize?')->and($query['prompt'])->toBe($prompt)->and($query['client_id'])->toBe($client->id);
    $this->get($url)->assertRedirect('/login');
    $this->assertGuest();

    // The other person then reaches the same question.
    signInByForm($this, $other = User::factory()->create());
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('oauth/Consent')->where('email', $other->email));
})->with([
    'a plain request' => [[], 'select_account'],
    'an app that asks for consent' => [['prompt' => 'consent'], 'select_account consent'],
]);

it('does not offer another account when the app asked for one particular person', function (): void {
    $user = User::factory()->create();
    $client = oauthClientFixture();
    $idToken = idTokenFor($this, $user, $client);

    askToSignIn($this, $client, ['id_token_hint' => $idToken, 'prompt' => 'consent'])->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('oauth/Consent')->where('switchAccountUrl', null));
});

it('tells apps only about the permissions a person can give', function (): void {
    $this->getJson('/.well-known/openid-configuration')->assertOk()->assertJsonPath('scopes_supported', ['openid', 'profile', 'email']);
});

it('accepts parameters it has no use for', function (array $extra): void {
    signInByForm($this, User::factory()->create());
    askToSignIn($this, oauthClientFixture(), $extra)->assertOk();
})->with([
    [['acr_values' => 'urn:example:level2 urn:example:level1']], [['claims' => '{"userinfo":{"name":{"essential":true}}}']],
    [['login_hint' => 'someone@example.com', 'ui_locales' => 'fr en', 'display' => 'page', 'unknown' => 'value']],
    [['nonce' => '', 'max_age' => '', 'prompt' => '']],
]);

it('answers a hint about a person only when that person is signed in', function (): void {
    $client = oauthClientFixture();
    $hint = idTokenFor($this, $meant = User::factory()->create(), $client);
    // The hint stays good after the ID token itself has ended.
    $this->travel(2)->hours();
    expect(answerToApp(askToSignIn($this, $client, ['id_token_hint' => $hint, 'prompt' => 'none'])))->toHaveKey('code');

    $this->post('/logout');
    signInByForm($this, $other = User::factory()->create());
    askToSignIn($this, $client, ['id_token_hint' => $hint, 'prompt' => 'none'])->assertRedirectContains('error=login_required');
    askToSignIn($this, $client, ['id_token_hint' => $hint])->assertRedirect('/login');
    // Somebody else signed in again, so there is no point in asking a third time.
    signInByForm($this, $other);
    askToSignIn($this, $client, ['id_token_hint' => $hint])->assertRedirectContains('error=login_required');
    askToSignIn($this, $client, ['id_token_hint' => $hint])->assertRedirect('/login');
    signInByForm($this, $meant);
    expect(answerToApp(askToSignIn($this, $client, ['id_token_hint' => $hint])))->toHaveKey('code');
});

it('refuses a hint that is not an ID token from Aether', function (string $kind): void {
    $client = oauthClientFixture();
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, User::factory()->create(), $client)))->json();
    [$header, $claims, $signature] = explode('.', $tokens['id_token']);
    $hint = match ($kind) {
        'access token' => $tokens['access_token'],
        'changed' => $header.'.'.rtrim(strtr(base64_encode('{"iss":"'.config('oidc.issuer').'","aud":"'.$client->id.'","sub":"someone"}'), '+/', '-_'), '=').'.'.$signature,
        'nonsense' => 'nonsense',
    };
    expect(answerToApp(askToSignIn($this, $client, ['id_token_hint' => $hint])))->toMatchArray(['error' => 'invalid_request']);
})->with(['access token', 'changed', 'nonsense']);

it('tells the app what was wrong with its request', function (array $extra, string $error): void {
    $client = oauthClientFixture();
    $answer = answerToApp(askToSignIn($this, $client, [...$extra, 'state' => 'the state & more']));
    expect($answer)->toMatchArray(['error' => $error, 'state' => 'the state & more'])->not->toHaveKey('code')
        ->and($answer['error_description'] ?? '')->not->toContain('attacker');
})->with([
    'token in the address' => [['response_type' => 'token'], 'unsupported_response_type'],
    'request object' => [['request' => 'attacker'], 'request_not_supported'],
    'request address' => [['request_uri' => 'https://attacker.example'], 'request_uri_not_supported'],
    'form post' => [['response_mode' => 'form_post'], 'invalid_request'],
    'plain PKCE' => [['code_challenge_method' => 'plain'], 'invalid_request'],
    'no PKCE' => [['code_challenge' => ''], 'invalid_request'],
    'none with something else' => [['prompt' => 'none login'], 'invalid_request'],
    'unknown prompt' => [['prompt' => 'attacker'], 'invalid_request'],
    'age that is no number' => [['max_age' => 'attacker'], 'invalid_request'],
    'age below zero' => [['max_age' => '-1'], 'invalid_request'],
    'unknown permission' => [['scope' => 'openid attacker'], 'invalid_scope'],
    'permission of machines' => [['scope' => 'openid stats:read'], 'invalid_scope'],
]);

it('keeps the query of a registered return address', function (): void {
    $client = oauthClientFixture();
    $client->update(['redirect_uris' => ['https://client.example/callback?tenant=7']]);
    $location = askToSignIn($this, $client, ['response_type' => 'token', 'state' => 'mine'])->headers->get('Location');
    expect($location)->toStartWith('https://client.example/callback?tenant=7&error=unsupported_response_type&');
});

it('leaves out a state that it could not read', function (): void {
    expect(answerToApp(askToSignIn($this, oauthClientFixture(), ['state' => ['nested']])))->toMatchArray(['error' => 'invalid_request'])->not->toHaveKey('state');
});

it('never sends an error to an address that is not of a working app', function (Closure $change): void {
    $client = oauthClientFixture();
    askToSignIn($this, $client, ['response_type' => 'token', ...$change($client)])->assertStatus(400)->assertHeaderMissing('Location')
        ->assertInertia(fn (Assert $page) => $page->component('oauth/Error'));
})->with([
    'another address' => [fn (): array => ['redirect_uri' => 'https://attacker.example/callback']],
    'an unknown app' => [fn (): array => ['client_id' => Str::uuid()->toString()]],
    'a suspended app' => [function (OAuthClient $client): array {
        $client->forceFill(['status' => 'suspended'])->save();

        return [];
    }],
    'a deleted app' => [function (OAuthClient $client): array {
        $client->forceFill(['revoked' => true])->save();

        return [];
    }],
]);

it('sends the browser itself to the app when a request inside Aether is wrong', function (): void {
    $response = $this->actingAs(User::factory()->create())
        ->get(oauthAuthorizeUrl([...oauthParameters(oauthClientFixture()), 'response_type' => 'token']), inertiaHeaders())->assertStatus(409);
    expect($response->headers->get('X-Inertia-Location'))->toStartWith('https://client.example/callback?error=unsupported_response_type');
});

it('tells the app when a silent request is not allowed, and shows people a page otherwise', function (): void {
    $client = oauthClientFixture(User::factory()->create());
    $client->forceFill(['status' => 'testing'])->save();
    signInByForm($this, User::factory()->create());
    expect(answerToApp(askToSignIn($this, $client, ['prompt' => 'none', 'state' => 'mine'])))->toMatchArray(['error' => 'access_denied', 'state' => 'mine']);
    askToSignIn($this, $client)->assertForbidden()->assertHeaderMissing('Location');
});

it('names an unknown grant type as the standard does', function (): void {
    $client = oauthClientFixture();
    $this->postJson('/oauth/token', ['grant_type' => 'password', 'client_id' => $client->id])->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');
    $this->postJson('/oauth/token', ['client_id' => $client->id])->assertStatus(400)->assertJsonPath('error', 'invalid_request');
});

it('lets the port differ for installed apps on the person\'s own computer only', function (string $address, bool $accepted): void {
    $client = desktopApp();
    signInByForm($this, User::factory()->create());
    $response = askToSignIn($this, $client, ['redirect_uri' => $address]);
    $accepted ? $response->assertOk() : $response->assertStatus(401)->assertHeaderMissing('Location');
})->with([
    ['http://127.0.0.1/callback', true], ['http://127.0.0.1:53421/callback', true], ['https://client.example/callback', true],
    ['http://127.0.0.1:53421/other', false], ['http://127.0.0.1:53421/callback?extra=1', false], ['http://127.0.0.1:53421/callback#part', false],
    ['http://localhost:53421/callback', false], ['http://[::1]:53421/callback', false], ['https://127.0.0.1:53421/callback', false],
    ['https://client.example:8443/callback', false], ['http://127.0.0.1:80@attacker.example/callback', false],
    ['http://user@127.0.0.1:53421/callback', false], ['http://127.0.0.1.attacker.example/callback', false], ['http://127.0.0.2:53421/callback', false],
]);

it('keeps the port exact for web and browser apps', function (string $type): void {
    $client = oauthClientFixture(confidential: $type === 'web');
    $client->update(['redirect_uris' => ['http://127.0.0.1:8765/callback']]);
    askToSignIn($this, $client, ['redirect_uri' => 'http://127.0.0.1:8766/callback'])->assertStatus(401)->assertHeaderMissing('Location');
    askToSignIn($this, $client)->assertRedirect('/login');
})->with(['web', 'spa']);

it('finishes the sign-in of an installed app on the port it chose, and asks every time', function (): void {
    $client = desktopApp();
    signInByForm($this, User::factory()->create());
    foreach (['http://127.0.0.1:50001/callback', 'http://127.0.0.1:50002/callback'] as $address) {
        askToSignIn($this, $client, ['redirect_uri' => $address])->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('oauth/Consent')->where('application.name', 'An app on your computer'));
        $code = answerToApp($this->post('/oauth/authorize', ['auth_token' => session('authToken')]), $address)['code'];
        $exchange = oauthExchange($client, $code);
        $this->postJson('/oauth/token', [...$exchange, 'redirect_uri' => 'http://127.0.0.1:1/callback'])->assertStatus(400);
        $this->postJson('/oauth/token', [...$exchange, 'redirect_uri' => $address])->assertOk();
    }
    expect(answerToApp(askToSignIn($this, $client, ['redirect_uri' => $address, 'prompt' => 'none']), $address)['error'])->toBe('consent_required')
        // An https:// link can only open the app it belongs to, so there the earlier answer counts.
        ->and(answerToApp(askToSignIn($this, $client, ['redirect_uri' => 'https://client.example/callback'])))->toHaveKey('code');
});

it('still accepts tokens from before the key was named', function (): void {
    $client = oauthClientFixture();
    $token = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, User::factory()->create(), $client)))->json('access_token');
    $claims = (new Parser(new JoseEncoder))->parse($token)->claims();
    $keys = app(OidcKeys::class);
    $configuration = Configuration::forAsymmetricSigner(new Sha256, $keys->privateKey(), $keys->publicKey());
    $older = $configuration->builder()->permittedFor($client->id)->identifiedBy($claims->get('jti'))->relatedTo($claims->get('sub'))
        ->issuedAt($claims->get('iat'))->canOnlyBeUsedAfter($claims->get('nbf'))->expiresAt($claims->get('exp'))->withClaim('scopes', $claims->get('scopes'))
        ->getToken($configuration->signer(), $configuration->signingKey())->toString();
    expect((new Parser(new JoseEncoder))->parse($older)->headers()->has('kid'))->toBeFalse()->and(oauthBearerWorks($older))->toBeTrue();
});

it('names the key in access tokens, and refuses an ID token in place of one', function (): void {
    $client = oauthClientFixture();
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, User::factory()->create(), $client)))->json();
    $header = (new Parser(new JoseEncoder))->parse($tokens['access_token'])->headers();
    expect($header->get('kid'))->toBe($this->getJson('/.well-known/jwks.json')->json('keys.0.kid'))
        ->and(oauthBearerWorks($tokens['access_token']))->toBeTrue()->and(oauthBearerWorks($tokens['id_token']))->toBeFalse();
    $this->getJson('/oauth/userinfo', ['Authorization' => 'Bearer '.$tokens['id_token']])->assertUnauthorized();
    // An ID token is no credential, so there is nothing to revoke either.
    $this->postJson('/oauth/revoke', ['client_id' => $client->id, 'token' => $tokens['id_token']])->assertOk();
    expect(Passport::token()->newQuery()->sole()->revoked)->toBeFalse();
});
