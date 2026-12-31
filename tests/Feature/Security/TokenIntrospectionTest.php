<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

function introspectionMachine(): OAuthClient
{
    $client = app(ClientRepository::class)->createClientCredentialsGrantClient('Pulse fixture');
    $client->forceFill(['status' => OAuthClientStatus::Live, 'app_type' => OAuthAppType::Machine, 'allowed_scopes' => ['stats:read']])->save();

    return $client;
}

function introspectionResource(OAuthClient $machine): OAuthClient
{
    $resource = oauthClientFixture(confidential: true);
    $resource->forceFill(['introspection_client_ids' => [$machine->getKey()]])->save();

    return $resource;
}

/** @return array<string, string> */
function introspectionCredentials(OAuthClient $resource, string $token): array
{
    return ['client_id' => $resource->getKey(), 'client_secret' => $resource->plainSecret, 'token' => $token];
}

it('allows only the explicitly authorized resource to inspect a machine token', function (): void {
    $machine = introspectionMachine();
    $resource = introspectionResource($machine);
    $token = $this->postJson('/oauth/token', ['client_id' => $machine->getKey(), 'client_secret' => $machine->plainSecret, 'grant_type' => 'client_credentials', 'scope' => 'stats:read'])->assertOk()->json('access_token');
    $response = $this->postJson('/oauth/introspect', introspectionCredentials($resource, $token))->assertOk()
        ->assertJsonPath('active', true)->assertJsonPath('client_id', $machine->getKey())
        ->assertJsonPath('scope', 'stats:read')->assertJsonPath('resource_client_id', $resource->getKey())
        ->assertJsonPath('client_type', 'm2m')->assertJsonPath('grant_type', 'client_credentials')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($response->json())->not->toHaveKeys(['sub', 'username', 'email', 'token', 'client_secret']);
    $otherMachine = introspectionMachine();
    $otherResource = introspectionResource($otherMachine);
    $this->postJson('/oauth/introspect', introspectionCredentials($otherResource, $token))->assertExactJson(['active' => false]);
});

it('supports Basic authentication and rejects mixed or incorrect credentials', function (): void {
    $machine = introspectionMachine();
    $resource = introspectionResource($machine);
    $basic = ['Authorization' => 'Basic '.base64_encode($resource->getKey().':'.$resource->plainSecret)];
    $this->postJson('/oauth/introspect', ['token' => 'invalid'], $basic)->assertOk()->assertExactJson(['active' => false]);
    $this->postJson('/oauth/introspect', introspectionCredentials($resource, 'invalid'), $basic)->assertStatus(400);
    $this->postJson('/oauth/introspect', ['token' => 'invalid'])->assertUnauthorized();
    $this->postJson('/oauth/introspect', [...introspectionCredentials($resource, 'invalid'), 'client_secret' => 'incorrect'])->assertUnauthorized();
    $this->getJson('/oauth/introspect')->assertStatus(405);
});

it('says nothing about a machine to an app that is no API, and refuses apps without a secret', function (): void {
    $resource = oauthClientFixture(confidential: true);
    $machine = introspectionMachine();
    $token = $this->postJson('/oauth/token', ['client_id' => $machine->getKey(), 'client_secret' => $machine->plainSecret, 'grant_type' => 'client_credentials', 'scope' => 'stats:read'])->assertOk()->json('access_token');
    $this->postJson('/oauth/introspect', introspectionCredentials($resource, $token))->assertOk()->assertExactJson(['active' => false]);
    $this->postJson('/oauth/introspect', introspectionCredentials($machine, $token))->assertUnauthorized()->assertJsonPath('error', 'access_denied');
    $resource->forceFill(['status' => OAuthClientStatus::Suspended])->save();
    $this->postJson('/oauth/introspect', introspectionCredentials($resource, $token))->assertUnauthorized();
    $public = oauthClientFixture();
    $this->postJson('/oauth/introspect', ['client_id' => $public->getKey(), 'token' => 'invalid'])->assertUnauthorized();
});

it('returns inactive for revoked expired malformed or tampered access tokens', function (string $condition): void {
    $machine = introspectionMachine();
    $resource = introspectionResource($machine);
    $token = $this->postJson('/oauth/token', ['client_id' => $machine->getKey(), 'client_secret' => $machine->plainSecret, 'grant_type' => 'client_credentials', 'scope' => 'stats:read'])->assertOk()->json('access_token');
    if ($condition === 'revoked') {
        Passport::token()->newQuery()->firstOrFail()->revoke();
    } elseif ($condition === 'expired') {
        Passport::token()->newQuery()->update(['expires_at' => now()->subMinute()]);
    } elseif ($condition === 'tampered') {
        $parts = explode('.', $token);
        $parts[2][0] = $parts[2][0] === 'a' ? 'b' : 'a';
        $token = implode('.', $parts);
    } else {
        $token = 'malformed-token';
    }
    $this->postJson('/oauth/introspect', introspectionCredentials($resource, $token))->assertOk()->assertExactJson(['active' => false]);
})->with(['revoked', 'expired', 'tampered', 'malformed']);

it('rechecks machine lifecycle scopes type and resource permission', function (string $condition): void {
    $machine = introspectionMachine();
    $resource = introspectionResource($machine);
    $token = $this->postJson('/oauth/token', ['client_id' => $machine->getKey(), 'client_secret' => $machine->plainSecret, 'grant_type' => 'client_credentials', 'scope' => 'stats:read'])->assertOk()->json('access_token');
    if ($condition === 'permission') {
        $resource->forceFill(['introspection_client_ids' => []])->save();
        $this->postJson('/oauth/introspect', introspectionCredentials($resource, $token))->assertExactJson(['active' => false]);

        return;
    }
    $machine->forceFill(match ($condition) {
        'suspended' => ['status' => OAuthClientStatus::Suspended],
        'scopes' => ['allowed_scopes' => []],
        'type' => ['app_type' => OAuthAppType::Web],
        'grant' => ['grant_types' => ['authorization_code']],
    })->save();
    $this->postJson('/oauth/introspect', introspectionCredentials($resource, $token))->assertExactJson(['active' => false]);
})->with(['suspended', 'scopes', 'type', 'grant', 'permission']);

it('never reveals user or refresh token metadata to an API of another developer', function (): void {
    $client = oauthClientFixture(confidential: true);
    $resource = introspectionResource($client);
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, User::factory()->create(), $client)))->assertOk();
    foreach (['access_token', 'refresh_token'] as $field) {
        $this->postJson('/oauth/introspect', introspectionCredentials($resource, $tokens->json($field)))->assertExactJson(['active' => false]);
    }
});

it('tells a web app about people\'s tokens from the apps of the same developer only', function (): void {
    $developer = User::factory()->create(['is_developer' => true]);
    $person = User::factory()->create();
    $app = oauthClientFixture($developer);
    $api = oauthClientFixture($developer, confidential: true);
    $stranger = oauthClientFixture(User::factory()->create(['is_developer' => true]), confidential: true);
    $withoutOwner = oauthClientFixture(confidential: true);
    $tokens = $this->postJson('/oauth/token', oauthExchange($app, oauthCode($this, $person, $app, 'openid email')))->assertOk();
    $token = $tokens->json('access_token');

    $answer = $this->postJson('/oauth/introspect', introspectionCredentials($api, $token))->assertOk()
        ->assertJsonPath('active', true)->assertJsonPath('sub', $person->public_id)->assertJsonPath('client_id', $app->id)
        ->assertJsonPath('scope', 'openid email')->assertJsonPath('grant_type', 'authorization_code')->json();
    expect(json_encode($answer))->not->toContain($person->email)->and($answer)->not->toHaveKeys(['username', 'email', 'name']);
    foreach ([$stranger, $withoutOwner] as $other) {
        $this->postJson('/oauth/introspect', introspectionCredentials($other, $token))->assertExactJson(['active' => false]);
    }
    // Neither of these gives access to anything.
    foreach (['refresh_token', 'id_token'] as $field) {
        $this->postJson('/oauth/introspect', introspectionCredentials($api, $tokens->json($field)))->assertExactJson(['active' => false]);
    }

    $person->forceFill(['suspended_at' => now()])->save();
    $this->postJson('/oauth/introspect', introspectionCredentials($api, $token))->assertExactJson(['active' => false]);
});

it('lets two apps without an owner check only their own tokens', function (): void {
    [$app, $other] = [oauthClientFixture(confidential: true), oauthClientFixture(confidential: true)];
    $token = $this->postJson('/oauth/token', oauthExchange($app, oauthCode($this, User::factory()->create(), $app)))->json('access_token');
    $this->postJson('/oauth/introspect', introspectionCredentials($app, $token))->assertJsonPath('active', true);
    $this->postJson('/oauth/introspect', introspectionCredentials($other, $token))->assertExactJson(['active' => false]);
});

it('rejects malformed protocol input without reflecting or flashing it', function (): void {
    $this->postJson('/oauth/introspect', ['token' => ['private-token'], 'client_secret' => ['secret']])->assertStatus(400)->assertDontSee('private-token');
    $this->postJson('/oauth/introspect?token=private-token', [])->assertStatus(400)->assertDontSee('private-token');
});

it('rate limits introspection separately from issuance', function (): void {
    config(['oauth.requests_per_minute' => 60]);
    $resource = introspectionResource(introspectionMachine());
    for ($attempt = 0; $attempt < 60; $attempt++) {
        $this->postJson('/oauth/introspect', introspectionCredentials($resource, 'invalid'))->assertOk();
    }
    $this->postJson('/oauth/introspect', introspectionCredentials($resource, 'invalid'))->assertStatus(429);
});
