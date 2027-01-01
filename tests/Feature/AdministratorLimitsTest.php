<?php

use App\Actions\Developer\RegisterApplication;
use App\Models\Consent;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = administratorFixture()->fresh();
});

/** The same account before and after it became an administrator, which only the database can do. */
function becomesAdministrator(User $user): User
{
    $user->forceFill(['is_admin' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    return $user->fresh();
}

describe('the developer pages', function (): void {
    it('are closed to administrators', function (bool $isDeveloper): void {
        $this->admin->forceFill(['is_developer' => $isDeveloper])->save();
        $this->actingAs($this->admin);
        foreach (['/developer', '/developer/apps', '/developer/apps/create', '/developer/apps/create-machine'] as $address) {
            $this->get($address)->assertForbidden();
        }
        $this->post('/developer/enable')->assertForbidden();
        $this->post('/developer/apps', ['app_type' => 'm2m', 'name' => 'Not allowed'])->assertForbidden();
        expect(OAuthClient::count())->toBe(0)->and($this->admin->fresh()->is_developer)->toBe($isDeveloper);
    })->with([[false], [true]]);

    it('refuse an app from someone who became an administrator meanwhile', function (): void {
        $developer = User::factory()->create(['is_developer' => true]);
        $this->actingAs($developer);
        becomesAdministrator(User::findOrFail($developer->id));
        expect(fn () => app(RegisterApplication::class)->handle($developer, ['app_type' => 'm2m', 'name' => 'Not allowed']))->toThrow(HttpException::class);
        expect(OAuthClient::count())->toBe(0);
    });
});

it('has no connected apps for administrators', function (): void {
    $this->actingAs($this->admin);
    $this->get('/security/connected-apps')->assertForbidden();
    $this->get('/overview')->assertOk()->assertInertia(fn (Assert $page) => $page->where('connectedApps', null));
});

describe('signing in to an app as an administrator', function (): void {
    it('shows a page that says why not', function (): void {
        $response = $this->actingAs($this->admin)->get(oauthAuthorizeUrl(oauthParameters(oauthClientFixture(), 'profile')));
        $response->assertForbidden()->assertInertia(fn (Assert $page) => $page->component('oauth/AdministratorAccount'));
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        $this->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertStatus(400);
        expect(Consent::count())->toBe(0);
    });

    it('answers a silent request with an error for the app', function (): void {
        $parameters = [...oauthParameters(oauthClientFixture(), 'profile'), 'prompt' => 'none'];
        $this->actingAs($this->admin)->get(oauthAuthorizeUrl($parameters))->assertRedirectContains('https://client.example/callback')
            ->assertRedirectContains('error=access_denied')->assertRedirectContains('state='.$parameters['state']);
    });

    it('can still choose another account', function (): void {
        $this->actingAs($this->admin)->get(oauthAuthorizeUrl([...oauthParameters(oauthClientFixture()), 'prompt' => 'select_account']))->assertRedirect('/login');
        $this->assertGuest();
    });

    it('ends what the account had before', function (): void {
        $person = User::factory()->create();
        $client = oauthClientFixture();
        $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $person, $client)))->assertOk()->json();
        $unusedCode = oauthCode($this, $person, $client);
        $this->get(oauthAuthorizeUrl([...oauthParameters($client), 'prompt' => 'consent']))->assertOk();
        $consentToken = session('authToken');
        $this->actingAs(becomesAdministrator($person));

        $this->post('/oauth/authorize', ['auth_token' => $consentToken])->assertForbidden();
        $this->postJson('/oauth/token', oauthExchange($client, $unusedCode))->assertUnauthorized();
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
        expect(oauthBearerWorks($tokens['access_token']))->toBeFalse();
    });
});
