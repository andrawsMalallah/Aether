<?php

use App\Models\Consent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->owner = User::factory()->create(['name' => 'Maya Haddad']);
});

/** Saves an approval for a fresh application and returns that application's name. */
function overviewConsentFixture(User $user): string
{
    $client = oauthClientFixture();
    $client->forceFill(['name' => 'Approved app for account '.$user->id, 'verified_at' => now()])->save();
    Consent::create(['user_id' => $user->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'granted_at' => now()]);

    return $client->name;
}

it('requires a signed-in verified account', function (): void {
    $this->get(route('account.overview'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('account.overview'))->assertRedirect(route('verification.notice'));
});

it('greets the owner without caching the page', function (): void {
    $response = $this->actingAs($this->owner)->get(route('account.overview'));

    $response->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('Overview')
            ->where('user.name', 'Maya Haddad')
            ->where('user.email', $this->owner->email)
            ->where('user.two_factor_enabled', false));
});

it('lists only the owner\'s connected apps without asking for the password', function (): void {
    $ownApp = overviewConsentFixture($this->owner);
    $foreignApp = overviewConsentFixture(User::factory()->create());

    $response = $this->actingAs($this->owner)
        ->get(route('account.overview'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('connectedApps.total', 1)
            ->where('connectedApps.items.0.name', $ownApp));
    assertPageLacks($response, $foreignApp);
});
