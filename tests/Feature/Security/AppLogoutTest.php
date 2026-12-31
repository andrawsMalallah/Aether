<?php

use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

function appWithLogout(): OAuthClient
{
    $client = oauthClientFixture();
    $client->update(['post_logout_redirect_uris' => ['https://client.example/signed-out']]);

    return $client;
}

/** @param array<string, mixed> $extra */
function logoutUrl(OAuthClient $client, array $extra = []): string
{
    return '/oauth/logout?'.http_build_query([
        'client_id' => $client->id, 'post_logout_redirect_uri' => 'https://client.example/signed-out', 'state' => 'mine', ...$extra,
    ]);
}

it('announces where apps send people to sign out', function (): void {
    $this->getJson('/.well-known/openid-configuration')->assertJsonPath('end_session_endpoint', config('oidc.issuer').'/oauth/logout');
});

it('asks first, then signs out and sends the person back to the app', function (): void {
    $user = User::factory()->create();
    $client = appWithLogout();
    $hint = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $user, $client)))->json('id_token');
    $this->travel(2)->hours();

    $page = $this->get(logoutUrl($client, ['id_token_hint' => $hint]))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('oauth/Logout')->where('email', $user->email)
            ->where('application', 'client.example')->where('returnUrl', 'https://client.example/signed-out?state=mine')->where('addressRefused', false));
    assertPageLacks($page, $hint);
    $this->assertAuthenticatedAs($user);

    $answer = $page->viewData('page')['props']['answer'];
    $this->post('/oauth/logout/confirm', $answer, inertiaHeaders())->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://client.example/signed-out?state=mine');
    $this->assertGuest();
    expect(AuditLog::query()->where('event', 'logout')->where('user_id', $user->id)->count())->toBe(1)
        // Only the browser is signed out. The app gives back its own tokens.
        ->and(Passport::token()->newQuery()->where('revoked', false)->exists())->toBeTrue();
});

it('goes straight back when nobody is signed in', function (): void {
    $this->get(logoutUrl(appWithLogout()))->assertRedirect('https://client.example/signed-out?state=mine');
});

it('works without an address, an app or anything else', function (): void {
    $this->get('/oauth/logout')->assertOk()->assertInertia(fn (Assert $page) => $page->where('email', null)->where('addressRefused', false));
    $user = User::factory()->create();
    $this->actingAs($user)->get('/oauth/logout')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('email', $user->email)->where('application', null)->where('returnUrl', null));
    $this->post('/oauth/logout/confirm')->assertRedirect('/');
    $this->assertGuest();
});

it('never sends people to an address the app did not register', function (Closure $change): void {
    $client = appWithLogout();
    $url = logoutUrl($client, $change($client, $this));
    $data = [];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $data);

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('email', null)->where('addressRefused', true)->where('returnUrl', null)->where('answer', []));
    $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('addressRefused', true));
    // Also when the page's own answer is changed on the way. Signing out still works.
    $this->post('/oauth/logout/confirm', $data)->assertRedirect('/');
    $this->assertGuest();
})->with([
    'another site' => [fn (): array => ['post_logout_redirect_uri' => 'https://attacker.example/']],
    'more than the address' => [fn (): array => ['post_logout_redirect_uri' => 'https://client.example/signed-out/more']],
    'the sign-in address' => [fn (): array => ['post_logout_redirect_uri' => 'https://client.example/callback']],
    'an unknown app' => [fn (): array => ['client_id' => Str::uuid()->toString()]],
    'no app' => [fn (): array => ['client_id' => '']],
    'a token that is not from Aether' => [fn (): array => ['id_token_hint' => 'nonsense']],
    'a token of another app' => [function (OAuthClient $client, $test): array {
        $other = oauthClientFixture();

        return ['id_token_hint' => $test->postJson('/oauth/token', oauthExchange($other, oauthCode($test, User::factory()->create(), $other)))->json('id_token')];
    }],
    'a suspended app' => [function (OAuthClient $client): array {
        $client->forceFill(['status' => 'suspended'])->save();

        return [];
    }],
]);

it('takes the app from the token when no client ID is given', function (): void {
    $client = appWithLogout();
    $hint = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, User::factory()->create(), $client)))->json('id_token');
    $this->get(logoutUrl($client, ['client_id' => '', 'id_token_hint' => $hint]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('returnUrl', 'https://client.example/signed-out?state=mine')->where('answer.client_id', $client->id));
});

it('accepts a form from the app, which changes nothing by itself', function (): void {
    $client = appWithLogout();
    $this->actingAs($user = User::factory()->create());
    $response = $this->post('/oauth/logout', ['client_id' => $client->id, 'post_logout_redirect_uri' => 'https://client.example/signed-out', 'state' => 'a b', 'other' => 'dropped'])->assertStatus(303);
    expect($response->headers->get('Location'))->toStartWith(route('passport.logout').'?')->not->toContain('dropped');
    $this->assertAuthenticatedAs($user);
    $this->get($response->headers->get('Location'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('returnUrl', 'https://client.example/signed-out?state=a+b'));
});

it('needs the page itself for the answer', function (): void {
    $route = app('router')->getRoutes()->getByName('passport.logout.confirm');
    expect($route->gatherMiddleware())->toContain('web')->and($route->methods())->toBe(['POST']);
    $this->get('/oauth/logout/confirm')->assertStatus(405);
});

it('lets an account that is closing or suspended sign out', function (array $state): void {
    $user = User::factory()->create();
    $user->forceFill($state)->save();
    $this->actingAs($user)->get('/oauth/logout')->assertOk();
    $this->post('/oauth/logout/confirm')->assertRedirect('/');
    $this->assertGuest();
})->with([[['deletion_requested_at' => '2026-12-31 10:00:00']], [['suspended_at' => '2026-12-31 10:00:00']]]);

it('limits how often the page can be asked for', function (): void {
    session()->start();
    $this->withCookie(config('session.cookie'), session()->getId());
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->get('/oauth/logout')->assertOk();
    }
    $this->get('/oauth/logout')->assertStatus(429);
});

it('lets developers register sign-out addresses with the same rules as return addresses', function (): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $form = ['app_type' => 'web', 'name' => 'Notes', 'homepage_url' => '', 'redirect_urls' => 'https://notes.example/callback', 'scopes' => ['openid']];
    $this->actingAs($owner);
    foreach (['http://notes.example/out' => 0, "https://notes.example/out\nhttps://notes.example/out" => 0, 'https://*.notes.example/out' => 0] as $addresses => $position) {
        $this->post(route('developer.apps.store'), [...$form, 'logout_urls' => $addresses])->assertSessionHasErrors("post_logout_redirect_uris.{$position}");
    }
    $this->post(route('developer.apps.store'), [...$form, 'logout_urls' => implode("\n", array_map(fn (int $number): string => "https://notes.example/{$number}", range(1, 11)))])
        ->assertSessionHasErrors('post_logout_redirect_uris');
    $this->post(route('developer.apps.store'), [...$form, 'app_type' => 'm2m', 'logout_urls' => 'https://notes.example/out'])->assertSessionHasErrors('logout_urls');

    $this->post(route('developer.apps.store'), [...$form, 'logout_urls' => "https://notes.example/out\n http://localhost:3000/out ", 'post_logout_redirect_uris' => ['https://attacker.example']])->assertSessionHasNoErrors();
    $client = OAuthClient::sole();
    expect($client->post_logout_redirect_uris)->toBe(['https://notes.example/out', 'http://localhost:3000/out']);
    $this->get(route('developer.apps.show', $client))->assertInertia(fn (Assert $page) => $page
        ->where('application.post_logout_redirect_uris', $client->post_logout_redirect_uris)->where('integration.end_session_endpoint', config('oidc.issuer').'/oauth/logout'));

    // No sign-in goes there, so neither the password nor a new check of the app is needed.
    $client->forceFill(['verified_at' => now()])->save();
    unset($form['app_type']);
    $this->put(route('developer.apps.update', $client), [...$form, 'logout_urls' => ''])->assertSessionHasNoErrors();
    expect($client->fresh()->post_logout_redirect_uris)->toBeNull()->and($client->fresh()->verified())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'client.updated')->sole()->details)->toBe(['changed' => ['sign-out addresses']]);
});

it('lets the port differ for installed apps after signing out too', function (): void {
    $client = oauthClientFixture();
    $client->forceFill(['app_type' => 'mobile', 'post_logout_redirect_uris' => ['http://127.0.0.1/out']])->save();
    $this->get(logoutUrl($client, ['post_logout_redirect_uri' => 'http://127.0.0.1:50001/out']))->assertRedirect('http://127.0.0.1:50001/out?state=mine');
});
