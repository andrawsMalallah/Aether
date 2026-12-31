<?php

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Services\Deployment\DatabaseReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const APP_SERVER = '203.0.113.10';
const STRANGER = '198.51.100.20';

beforeEach(function (): void {
    // The readiness answer is kept in a file, which test processes running side by side would share.
    config(['cache.stores.file' => ['driver' => 'array']]);
    $this->client = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
});

function requestFrom(object $test, string $address): object
{
    return $test->withServerVariables(['REMOTE_ADDR' => $address]);
}

/** @return array<string, string> a well-formed request that fails, because the code or token does not exist */
function junkRequest(string $endpoint, string $clientId, string $secret): array
{
    return ['client_id' => $clientId, 'client_secret' => $secret, ...$endpoint === 'token'
        ? ['grant_type' => 'authorization_code', 'code' => 'junk', 'redirect_uri' => 'https://client.example/callback', 'code_verifier' => str_repeat('a', 64)]
        : ['token' => 'junk']];
}

it('lets a stranger with a wrong secret block only themselves', function (string $endpoint): void {
    $wrong = junkRequest($endpoint, $this->client->id, 'wrong');
    for ($attempt = 0; $attempt < 60; $attempt++) {
        requestFrom($this, STRANGER)->postJson('/oauth/'.$endpoint, $wrong)->assertUnauthorized();
    }
    requestFrom($this, STRANGER)->postJson('/oauth/'.$endpoint, $wrong)->assertTooManyRequests()->assertHeader('Retry-After');

    // Only an API may ask about tokens.
    $this->client->forceFill(['introspection_client_ids' => [(string) Str::uuid()]])->save();
    $status = ['token' => 400, 'revoke' => 200, 'introspect' => 200][$endpoint];
    requestFrom($this, APP_SERVER)->postJson('/oauth/'.$endpoint, junkRequest($endpoint, $this->client->id, $this->client->plainSecret))->assertStatus($status);
})->with(['token', 'revoke', 'introspect']);

it('keeps a real app working when people send it made-up codes', function (): void {
    for ($attempt = 0; $attempt < 130; $attempt++) {
        requestFrom($this, APP_SERVER)->postJson('/oauth/token', junkRequest('token', $this->client->id, $this->client->plainSecret))->assertBadRequest();
    }
    $code = oauthCode($this, User::factory()->create(), $this->client);
    requestFrom($this, APP_SERVER)->postJson('/oauth/token', oauthExchange($this->client, $code))->assertOk();
});

it('gives each app 600 requests a minute from one sender', function (string $endpoint): void {
    expect(config('oauth.requests_per_minute'))->toBe(600);
    config(['oauth.requests_per_minute' => 5]);
    $junk = junkRequest($endpoint, $this->client->id, $this->client->plainSecret);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        expect(requestFrom($this, APP_SERVER)->postJson('/oauth/'.$endpoint, $junk)->getStatusCode())->not->toBe(429);
    }
    requestFrom($this, APP_SERVER)->postJson('/oauth/'.$endpoint, $junk)->assertTooManyRequests();

    // Neither another app on the same server nor the same app elsewhere is held up by it.
    $other = oauthClientFixture(User::factory()->create(), true);
    expect(requestFrom($this, APP_SERVER)->postJson('/oauth/'.$endpoint, junkRequest($endpoint, $other->id, $other->plainSecret))->getStatusCode())->not->toBe(429)
        ->and(requestFrom($this, STRANGER)->postJson('/oauth/'.$endpoint, $junk)->getStatusCode())->not->toBe(429);
})->with(['token', 'revoke', 'introspect']);

it('stops a sender that keeps inventing apps', function (): void {
    for ($attempt = 0; $attempt < 120; $attempt++) {
        requestFrom($this, STRANGER)->postJson('/oauth/token', junkRequest('token', (string) Str::uuid(), 'wrong'))->assertUnauthorized();
    }
    requestFrom($this, STRANGER)->postJson('/oauth/token', junkRequest('token', (string) Str::uuid(), 'wrong'))->assertTooManyRequests();
});

it('limits everything one sender asks for, also when no app is refused', function (): void {
    config(['oauth.requests_per_minute' => 5]);
    for ($attempt = 0; $attempt < 10; $attempt++) {
        requestFrom($this, STRANGER)->postJson('/oauth/token', ['client_id' => 'invented-'.$attempt])->assertBadRequest();
    }
    requestFrom($this, STRANGER)->postJson('/oauth/token', ['client_id' => 'invented'])->assertTooManyRequests();
});

it('writes one lockout record a minute for each address', function (): void {
    $lockouts = fn (): int => AuditLog::where('event', OAuthAuditEvent::LoginLockedOut)->count();
    $signIn = fn (string $address, string $email) => requestFrom($this, $address)->postJson('/login', ['email' => $email, 'password' => 'wrong']);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $signIn(STRANGER, 'someone@example.test')->assertUnprocessable();
    }
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $signIn(STRANGER, 'someone@example.test')->assertTooManyRequests()->assertHeader('Retry-After');
    }
    expect($lockouts())->toBe(1);

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $signIn(APP_SERVER, 'someone@example.test');
    }
    expect($lockouts())->toBe(2);

    $this->travel(61)->seconds();
    for ($attempt = 0; $attempt < 7; $attempt++) {
        $signIn(STRANGER, 'someone@example.test');
    }
    expect($lockouts())->toBe(3);
});

it('asks the database at most once every ten seconds whether Aether is ready', function (): void {
    $this->mock(DatabaseReadiness::class)->shouldReceive('ready')->twice()->andReturn(true, false);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->get('/ready')->assertOk()->assertContent('Ready');
    }
    $this->travel(11)->seconds();
    $this->get('/ready')->assertStatus(503)->assertContent('Unavailable');
    $this->get('/ready')->assertStatus(503);
});

it('starts one readiness check at a time and gives the last answer meanwhile', function (): void {
    $during = null;
    $this->mock(DatabaseReadiness::class)->shouldReceive('ready')->twice()->andReturnUsing(
        fn (): bool => true,
        function () use (&$during): bool {
            // Somebody else asks while this check is still running.
            if ($during === null) {
                $during = 0;
                $during = $this->get('/ready')->status();
            }

            return false;
        },
    );
    $this->get('/ready')->assertOk();
    $this->travel(11)->seconds();
    $this->get('/ready')->assertStatus(503);
    expect($during)->toBe(200);
});

it('searches the browser apps once, not for every request that names a web address', function (): void {
    $searches = 0;
    DB::listen(function ($query) use (&$searches): void {
        $searches += (int) (str_starts_with($query->sql, 'select') && str_contains($query->sql, 'oauth_clients') && str_contains($query->sql, 'app_type'));
    });
    foreach (['https://one.example', 'https://two.example', 'https://client.example', 'https://one.example'] as $origin) {
        $this->getJson('/.well-known/jwks.json', ['Origin' => $origin])->assertOk();
    }
    expect($searches)->toBe(1);
});

it('lets a new browser app call at once, and a suspended one no longer', function (): void {
    $asks = fn () => $this->getJson('/.well-known/jwks.json', ['Origin' => 'https://notes.example']);
    $asks()->assertHeaderMissing('Access-Control-Allow-Origin');

    $app = oauthClientFixture(User::factory()->create());
    $app->forceFill(['redirect_uris' => ['https://notes.example/callback']])->save();
    $asks()->assertHeader('Access-Control-Allow-Origin', 'https://notes.example');

    OAuthClient::findOrFail($app->id)->forceFill(['revoked' => true])->save();
    $asks()->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('counts app logos apart from sign-ins, for each person', function (): void {
    $person = User::factory()->create();
    $logo = route('passport.client.logo', $this->client);
    $this->get($logo)->assertRedirect('/login');
    // More than the sign-in limit of 30. There is no picture, which counts all the same.
    $this->actingAs($person);
    for ($request = 0; $request < 31; $request++) {
        $this->get($logo)->assertForbidden()->assertHeader('X-RateLimit-Limit', '240');
    }

    $this->get(oauthAuthorizeUrl(oauthParameters($this->client)))->assertOk()->assertHeader('X-RateLimit-Limit', '30')->assertHeader('X-RateLimit-Remaining', '29');
});
