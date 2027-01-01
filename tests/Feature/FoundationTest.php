<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('issues OAuth credentials without local signing key files', function (): void {
    $originalPath = Passport::$keyPath;
    Passport::loadKeysFrom(storage_path('framework/no-test-keys-'.Str::uuid()));
    try {
        expect(file_exists(Passport::keyPath('oauth-private.key')))->toBeFalse();
        $user = User::factory()->create();
        $client = oauthClientFixture($user, true);
        $code = oauthCode($this, $user, $client);
        $this->postJson('/oauth/token', oauthExchange($client, $code))->assertOk()->assertJsonStructure(['access_token', 'id_token']);
    } finally {
        Passport::$keyPath = $originalPath;
    }
});

it('serves the public pages with a title and summary in the document', function (string $path, string $component, string $title): void {
    $this->get($path)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component)->where('auth.user', null))
        ->assertSee('<title data-inertia>'.$title.' · Aether</title>', false)
        ->assertSee('<meta name="description" content="', false)
        ->assertSee('<link rel="icon" type="image/svg+xml" href="'.Vite::asset('resources/images/favicon.svg').'">', false)
        ->assertDontSee('tailwind');
})->with([
    ['/', 'Home', 'Sign in once, stay in charge'],
    ['/terms', 'legal/Terms', 'Terms of service'],
    ['/privacy', 'legal/Privacy', 'Privacy policy'],
    ['/report', 'legal/Report', 'Report a problem'],
]);

it('loads the script of the page with the main script, and the fonts early on the home page only', function (): void {
    $font = 'rel="preload" href="'.Vite::asset('resources/fonts/onest-variable.woff2').'"';

    $this->get('/')->assertOk()->assertSee('src="'.Vite::asset('resources/js/pages/Home.vue').'"', false)->assertSee($font, false);
    $this->get('/login')->assertOk()->assertSee('src="'.Vite::asset('resources/js/pages/auth/Login.vue').'"', false)->assertDontSee($font, false);
});

// From configuration, never from the request: a forged Host header must not change the addresses shown.
it('gives the home page the configured server address', function (): void {
    config(['oidc.issuer' => 'https://id.aether.example']);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('issuer', 'https://id.aether.example'));
});

it('tells the home page who is signed in, until they sign out', function (bool $verified): void {
    $user = User::factory()->create(['email_verified_at' => $verified ? now() : null]);

    $this->actingAs($user)->get('/')->assertInertia(fn (Assert $page) => $page->where('auth.user.name', $user->name));
    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
})->with(['verified' => true, 'unverified' => false]);

// The script must stay blocking and in <head>, otherwise the page flashes the wrong theme.
it('sets the saved theme before the page is painted', function (string $path): void {
    $this->get($path)->assertOk()
        ->assertSeeInOrder(['<script src="'.Vite::asset('resources/js/theme.js').'"></script>', '</head>'], false);
})->with(['landing page' => '/', 'application page' => '/login', 'reading page' => '/privacy']);

it('answers the liveness check with plain text, also during maintenance', function (): void {
    // Kept in this process, so that tests running side by side do not see it.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app()->maintenanceMode()->activate(['status' => 503]);

    $this->get('/up')->assertOk()->assertContent('OK')->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
});

it('does not expose exception details in an unknown API response', function (): void {
    $this->getJson('/api/unknown')
        ->assertNotFound()
        ->assertJsonMissingPath('exception')
        ->assertJsonMissingPath('trace');
});

it('creates the foundation schema in an isolated test database', function (): void {
    expect(Schema::hasTable('users'))->toBeTrue()
        ->and(Schema::hasTable('sessions'))->toBeTrue()
        ->and(Schema::hasTable('jobs'))->toBeTrue()
        ->and(Schema::hasTable('cache'))->toBeTrue();

    $user = User::factory()->create();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => $user->email]);
});
