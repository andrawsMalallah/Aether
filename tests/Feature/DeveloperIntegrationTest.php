<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;
use App\Models\User;
use App\Support\IntegrationExamples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $attributes */
function integrationClient(User $owner, OAuthAppType $type, array $attributes = []): OAuthClient
{
    $machine = $type === OAuthAppType::Machine;
    $client = oauthClientFixture($owner, in_array($type, [OAuthAppType::Web, OAuthAppType::Machine], true));
    $client->forceFill([
        'app_type' => $type,
        'grant_types' => $machine ? ['client_credentials'] : ['authorization_code', 'refresh_token'],
        'redirect_uris' => $machine ? [] : ['https://your-app.example/auth/callback'],
        'allowed_scopes' => $machine ? ['stats:read'] : ['openid'],
        ...$attributes,
    ])->save();

    return $client;
}

it('shows saved web integration settings using the canonical issuer without credentials or privileged capabilities', function (): void {
    config(['oidc.issuer' => 'https://identity.example']);
    $owner = User::factory()->create(['is_developer' => true]);
    $client = integrationClient($owner, OAuthAppType::Web, [
        'allowed_scopes' => ['openid', 'email'], 'redirect_uris' => ['https://client.example/callback?next=%2Fnotes&source=login'],
    ]);

    $response = $this->actingAs($owner)->get(route('developer.apps.show', $client));
    $response->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('developer/Show')
            ->where('application.id', $client->id)
            ->where('application.redirect_uris', $client->redirect_uris)
            ->where('integration', [
                'issuer' => 'https://identity.example',
                'token_endpoint' => 'https://identity.example/oauth/token',
                'revocation_endpoint' => 'https://identity.example/oauth/revoke',
            ]));
    expect(array_keys(inertiaProps($response)['application']['scopes']))->toBe(['openid', 'email']);
    assertPageLacks($response, $client->plainSecret, $client->secret, 'stats:read', '/oauth/introspect', 'client_credentials');

    $client->forceFill(['allowed_scopes' => ['openid'], 'redirect_uris' => ['https://client.example/new-callback']])->save();
    $updated = $this->get(route('developer.apps.show', $client))->assertOk();
    assertPageHas($updated, 'https://client.example/new-callback');
    assertPageLacks($updated, 'source=login');
    expect(array_keys(inertiaProps($updated)['application']['scopes']))->toBe(['openid']);
});

it('keeps integration instructions behind verified owner access', function (): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($owner, true);
    $this->get(route('developer.apps.show', $client))->assertRedirect('/login');
    $this->actingAs(User::factory()->unverified()->create(['is_developer' => true]))
        ->get(route('developer.apps.show', $client))->assertRedirect('/email/verify');
    $this->actingAs(User::factory()->create(['is_developer' => true]))
        ->get(route('developer.apps.show', $client))->assertForbidden();
    $refused = $this->get(route('developer.apps.show', $client), inertiaHeaders())->assertForbidden();
    expect(inertiaPage($refused)['component'])->toBe('Error')->and(inertiaProps($refused))->not->toHaveKeys(['application', 'examples']);
});

it('sends the example files byte for byte and only for the application\'s own type', function (OAuthAppType $type, string $folder, array $filenames): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $client = integrationClient($owner, $type);
    $response = $this->actingAs($owner)->get(route('developer.apps.show', $client))->assertOk();

    $examples = inertiaProps($response)['examples'];
    expect(array_keys($examples))->toBe($filenames)->and($examples)->toBe(IntegrationExamples::for($type));
    foreach ($filenames as $filename) {
        expect($examples[$filename])->toBe(file_get_contents(resource_path("examples/$folder/$filename")));
        if (str_starts_with($examples[$filename], '<?php')) {
            expect(token_get_all($examples[$filename], TOKEN_PARSE))->not->toBeEmpty();
        }
    }
    assertPageLacks($response, ...array_filter([$client->plainSecret, $client->secret]));
    // Inside the document the source is data: none of its tags may reach the page as markup.
    $response->assertDontSee('<script setup>', false);
})->with([
    'Web' => [OAuthAppType::Web, 'laravel', ['oidc.php', 'AetherExampleCallbackRequest.php', 'RevokeAetherExampleToken.php', 'AetherExampleController.php', 'web.php', 'aether-example.blade.php']],
    'Browser' => [OAuthAppType::Spa, 'browser', ['auth.js', 'App.vue', 'example.css']],
    'Mobile' => [OAuthAppType::Mobile, 'mobile', []],
    'Machine' => [OAuthAppType::Machine, 'machine', ['aether-machine.php', 'ReadAetherStats.php']],
]);

it('keeps the security measures in the published examples', function (): void {
    $laravel = implode("\n", IntegrationExamples::for(OAuthAppType::Web));
    $browser = implode("\n", IntegrationExamples::for(OAuthAppType::Spa));

    expect($laravel)->toContain('ShouldBeEncrypted', 'aether_attempt_expires', '@csrf', "{{ \$identity['subject'] }}")
        ->and($browser)->toContain('credentials: "omit"', 'protocol.None()', 'expectedNonce: attempt.nonce', 'expectedState: attempt.state', 'enableNonRepudiationChecks')
        ->not->toContain('VITE_AETHER_CLIENT_SECRET');
});

it('sends no integration settings for unavailable applications beyond their reference values', function (): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $client = integrationClient($owner, OAuthAppType::Web, ['status' => OAuthClientStatus::Suspended]);
    $this->actingAs($owner)->get(route('developer.apps.show', $client))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('application.status', 'Suspended')
            ->where('canPublish', false)->where('canRegenerate', false));
    $this->get(route('developer.apps.index'))->assertInertia(fn (Assert $page) => $page->where('applications.data.0.canUpdate', false));
});
