<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\AssertionFailedError;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->owner = User::factory()->create(['name' => 'Maya Haddad', 'two_factor_secret' => encrypt('private-two-factor-secret')]);
});

it('renders the overview through Inertia with only the allowed user fields', function (): void {
    $response = $this->actingAs($this->owner)->get(route('account.overview'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('Overview')
        ->where('auth.user', ['name' => 'Maya Haddad', 'avatarUrl' => null, 'canAccessAdministration' => false]));
    expect(array_keys(inertiaProps($response)['user']))
        ->toBe(['name', 'email', 'pending_email', 'avatar_url', 'two_factor_enabled']);
    assertPageLacks($response, $this->owner->password, $this->owner->remember_token, $this->owner->two_factor_secret, 'private-two-factor-secret');
});

it('never caches Inertia pages', function (): void {
    $this->actingAs($this->owner);

    $this->get(route('account.overview'))->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('account.overview'), inertiaHeaders())->assertOk()
        ->assertHeader('X-Inertia', 'true')->assertHeader('Cache-Control', 'no-store, private');
});

it('keeps the exact content security policy without inline styles', function (): void {
    $response = $this->actingAs($this->owner)->get(route('account.overview'));

    $response->assertHeader('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'; frame-src 'none'; script-src-attr 'none'; style-src-attr 'none'")
        ->assertDontSee('<style', false)->assertDontSee(' style=', false)->assertSee('/build/assets/', false);
});

it('encrypts saved history and records nothing for developer tools', function (): void {
    $response = $this->actingAs($this->owner)->get(route('account.overview'));

    expect(inertiaPage($response)['encryptHistory'])->toBeTrue()->and(config('inertia.devtools.enabled'))->toBeFalse()->and(config('inertia.ssr.enabled'))->toBeFalse();
});

it('shows a status message once', function (): void {
    $this->actingAs($this->owner)->withSession(['status' => 'Saved.', '_flash' => ['old' => ['status'], 'new' => []]]);

    expect(inertiaPage($this->get(route('account.overview')))['flash'])->toBe(['status' => 'Saved.'])
        ->and(inertiaPage($this->get(route('account.overview'))))->not->toHaveKey('flash');
});

it('explains the verification status in words', function (): void {
    $this->actingAs($this->owner)->withSession(['status' => 'verification-link-sent']);

    expect(inertiaPage($this->get(route('account.overview')))['flash']['status'])
        ->toBe('A new verification link has been sent to your email address.');
});

it('does not repeat a message after an answer that is not a page', function (): void {
    Route::middleware('web')->get('/_test/file', fn () => response('file'));
    $this->actingAs($this->owner)->withSession(['status' => 'Saved.', '_flash' => ['old' => ['status'], 'new' => []]]);

    $this->get('/_test/file')->assertOk();
    expect(inertiaPage($this->get(route('account.overview'))))->not->toHaveKey('flash');
});

it('returns the error page for Inertia requests', function (int $status, string $heading): void {
    Route::middleware('web')->get('/_test/failure', fn () => $status === 500 ? throw new RuntimeException('private failure detail') : abort($status, 'private failure detail'));

    $response = $this->actingAs($this->owner)->get('/_test/failure', inertiaHeaders());

    $response->assertStatus($status)->assertHeader('X-Inertia', 'true')->assertHeader('Cache-Control', 'no-store, private')
        ->assertDontSee('private failure detail');
    expect(inertiaPage($response)['component'])->toBe('Error')
        ->and(inertiaProps($response))->toMatchArray(['status' => $status, 'heading' => $heading]);
})->with([[403, 'Not allowed'], [404, 'Page not found'], [429, 'Too many requests'], [500, 'Something went wrong']]);

it('gives a refused form the address of the page with the form', function (?string $page, string $address): void {
    Route::middleware('web')->post('/_test/refused', fn () => abort(403));

    $response = $this->post('/_test/refused', [], [...inertiaHeaders(), ...($page === null ? [] : ['X-Aether-Page' => $page])]);

    // The address of the form itself accepts no reload.
    $response->assertForbidden()->assertJsonPath('component', 'Error')->assertJsonPath('url', $address);
})->with([
    'the page' => ['/security/sessions?page=2', '/security/sessions?page=2'],
    'another site' => ['//evil.example/login', '/_test/refused'],
    'another site with a backslash' => ['/\\evil.example', '/_test/refused'],
    'a complete address' => ['https://evil.example', '/_test/refused'],
    'nothing' => [null, '/_test/refused'],
]);

it('returns the error page for unknown addresses and expired forms', function (): void {
    $this->get('/missing-page', inertiaHeaders())->assertNotFound()->assertHeader('X-Inertia', 'true');

    Route::middleware('web')->post('/_test/expired', fn () => throw new TokenMismatchException);
    $response = $this->post('/_test/expired', [], inertiaHeaders());
    $response->assertStatus(419);
    expect(inertiaProps($response)['heading'])->toBe('Page expired');
});

it('returns a refused form to the page it was sent from', function (string $page, string $expected): void {
    $this->get('/login')->assertOk();

    $this->post(route('register.store'), [], [...inertiaHeaders(), 'X-Aether-Page' => $page])
        ->assertRedirect($expected);
})->with([
    'the page with the form' => ['/register?from=app', '/register?from=app'],
    'another site' => ['https://attacker.example/', '/login'],
    'another site without a scheme' => ['//attacker.example/', '/login'],
    'another site after an at sign' => ['@attacker.example/', '/login'],
]);

it('ignores the page address outside Inertia requests', function (): void {
    $this->get('/login')->assertOk();

    $this->post(route('register.store'), [], ['X-Aether-Page' => '/register'])->assertRedirect('/login');
});

it('shows the same error page on a full page load, without shared account data', function (): void {
    $response = $this->actingAs($this->owner)->get('/missing-page')->assertNotFound()->assertHeaderMissing('X-Inertia')
        ->assertHeader('Content-Type', 'text/html; charset=utf-8');

    expect(inertiaPage($response)['component'])->toBe('Error')
        ->and(inertiaPage($response)['version'])->toBe(inertiaHeaders()['X-Inertia-Version'])
        ->and(inertiaProps($response))->toBe(['status' => 404, 'heading' => 'Page not found', 'description' => 'We could not find this page. Check the address and try again.']);
});

it('answers in plain text when even the error page cannot be shown', function (int $status, string $message): void {
    Route::get('/_test/broken', fn () => $status === 500 ? throw new RuntimeException('private failure detail') : abort($status));
    config(['inertia.ssr.enabled' => false]);
    Inertia::setRootView('missing-view');

    $this->get('/_test/broken')->assertStatus($status)->assertContent($message)
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Frame-Options', 'DENY');
})->with([
    [404, 'Page not found. We could not find this page. Check the address and try again.'],
    [500, 'Something went wrong. Aether cannot complete this request right now. Try again later.'],
]);

it('signs out inside the app and makes the history unreadable', function (): void {
    $this->actingAs($this->owner)->post(route('logout'), [], inertiaHeaders())
        ->assertRedirect('/');
    $this->assertGuest();
    expect(inertiaPage($this->get('/', inertiaHeaders())->assertOk()))->toMatchArray(['component' => 'Home', 'clearHistory' => true]);
});

it('lists only real routes for the browser', function (): void {
    $routes = json_decode(file_get_contents(resource_path('js/routes.json')), true);

    expect($routes)->not->toBeEmpty();
    foreach ($routes as $name => $path) {
        expect(Route::getRoutes()->getByName($name)?->uri())->toBe($path === '/' ? '/' : ltrim($path, '/'), $name);
    }
});

it('finds values that JSON would escape', function (): void {
    Route::middleware('web')->get('/_test/page', fn () => Inertia::render('Error', ['callback' => 'https://client.example/callback']));
    $response = $this->get('/_test/page');

    expect($response->getContent())->not->toContain('https://client.example/callback');
    assertPageHas($response, 'https://client.example/callback');
    expect(fn () => assertPageLacks($response, 'https://client.example/callback'))->toThrow(AssertionFailedError::class);
});

it('shows the preferences page to a signed-in, verified person only', function (): void {
    $this->get(route('account.preferences'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create())->get(route('account.preferences'))->assertRedirect(route('verification.notice'));
    $this->actingAs($this->owner)->get(route('account.preferences'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Preferences'));
});

it('shares the address of the profile photo, not where it is stored', function (): void {
    $this->owner->forceFill(['avatar_path' => 'avatars/private-file-name.png'])->save();

    $response = $this->actingAs($this->owner)->get(route('account.preferences'));

    $response->assertInertia(fn (Assert $page) => $page->where('auth.user.avatarUrl', $this->owner->avatarUrl()));
    expect($this->owner->avatarUrl())->toStartWith(route('account.avatar').'?version=');
    assertPageLacks($response, 'private-file-name');
});
