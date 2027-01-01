<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

/** @return array<string, array{Closure, string}> */
function unfinishedAccounts(): array
{
    return [
        'first sign-in' => [fn () => User::factory()->needsFirstSignIn()->create(), '/setup/account'],
        'waiting for a verified address' => [fn () => User::factory()->unverified()->create(), '/email/verify'],
        'waiting for an email change' => [fn () => User::factory()->pendingEmail('new@example.test')->create(), '/email/verify'],
        'administrator without two-factor' => [fn () => User::factory()->create(['is_admin' => true]), '/setup/two-factor'],
    ];
}

it('sends every other page to the step that is missing', function (Closure $account, string $page): void {
    $this->actingAs($account()->fresh())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $client = oauthClientFixture();
    foreach (['/overview', '/developer', '/developer/apps', '/settings/profile', '/security/2fa', '/security/sessions', '/admin/users', oauthAuthorizeUrl(oauthParameters($client))] as $address) {
        $this->get($address)->assertRedirect($page)->assertSessionHas('url.intended', fn (string $intended): bool => str_contains($intended, parse_url($address, PHP_URL_PATH)));
    }
    $this->put('/settings/email', ['email' => 'other@example.test', 'current_password' => 'password'])->assertRedirect($page);
    $this->post('/oauth/authorize', ['auth_token' => 'any'])->assertRedirect($page);
    Notification::assertNothingSent();
})->with(unfinishedAccounts());

it('keeps the public pages and signing out open', function (Closure $account): void {
    $this->actingAs($account()->fresh());
    foreach (['/', '/terms', '/privacy', '/report', '/oauth/logout'] as $address) {
        $this->get($address)->assertOk();
    }
    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
})->with(unfinishedAccounts());

it('opens only the pages of the step that is missing', function (Closure $account, string $page): void {
    $this->actingAs($account()->fresh())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    foreach (['/setup/account', '/email/verify', '/setup/two-factor'] as $address) {
        $address === $page ? $this->get($address)->assertOk() : $this->get($address)->assertRedirect($page);
    }
})->with(unfinishedAccounts());

it('keeps an account that is not finished out of administration', function (): void {
    $admin = administratorFixture();
    expect($admin->canAccessAdministration())->toBeTrue();
    foreach ([['must_change_password' => true], ['pending_email' => 'new@example.test'], ['two_factor_confirmed_at' => null], ['email_verified_at' => null]] as $missing) {
        expect((clone $admin)->forceFill($missing)->canAccessAdministration())->toBeFalse();
    }
});

describe('signing in to an app', function (): void {
    it('answers a silent request with an error instead of a page', function (Closure $account): void {
        $parameters = [...oauthParameters(oauthClientFixture(), 'profile'), 'prompt' => 'none'];
        $this->actingAs($account()->fresh())->get(oauthAuthorizeUrl($parameters))
            ->assertRedirectContains('https://client.example/callback')
            ->assertRedirectContains('error=interaction_required')->assertRedirectContains('state='.$parameters['state']);
    })->with(unfinishedAccounts());

    it('continues to the app once the account is finished', function (): void {
        $user = User::factory()->unverified()->create();
        $address = oauthAuthorizeUrl(oauthParameters(oauthClientFixture()));
        $this->get($address)->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirectContains('/oauth/authorize');
        $this->get($address)->assertRedirect('/email/verify');
        $this->travel(10)->minutes();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))
            ->assertRedirectContains('/oauth/authorize');
        $this->get($address)->assertOk();
    });

    it('asks a slow person to sign in once more when the app wants a recent sign-in', function (array $wish): void {
        $user = User::factory()->unverified()->create();
        $address = oauthAuthorizeUrl([...oauthParameters(oauthClientFixture()), ...$wish]);
        $signIn = fn () => $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirectContains('/oauth/authorize');
        $this->get($address)->assertRedirect('/login');
        $signIn();
        $this->get($address)->assertRedirect('/email/verify');
        $this->travel(10)->minutes();
        auth()->user()->markEmailAsVerified();

        $this->get($address)->assertRedirect('/login');
        $signIn();
        $this->get($address)->assertOk();
    })->with([[['max_age' => '60']], [['prompt' => 'login']]]);

    it('keeps the apps that are signed in working while an email change waits', function (): void {
        $user = User::factory()->create();
        $client = oauthClientFixture();
        $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $user, $client)))->assertOk()->json();
        $user->forceFill(['pending_email' => 'new@example.test', 'pending_email_requested_at' => now()])->save();

        $this->getJson('/oauth/userinfo', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertOk();
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $tokens['refresh_token']])->assertOk();
    });
});
