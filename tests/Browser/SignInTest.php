<?php

use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use Pest\Browser\ServerManager;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create(['name' => 'Maya Haddad', 'is_developer' => true]);
});

/** The callback is this test server under another name, which the browser treats as another site. */
function clientSignIn(User $owner): string
{
    $client = oauthClientFixture($owner, true);
    $client->forceFill(['name' => 'Notes', 'verified_at' => now(), 'redirect_uris' => [str_replace('127.0.0.1', 'localhost', ServerManager::instance()->http()->rewrite('/privacy'))]])->save();

    return oauthAuthorizeUrl(oauthParameters($client));
}

it('signs in from an app and returns to it after Allow', function (): void {
    $page = openStill(clientSignIn($this->user))->assertPathIs('/login');
    $page->script('window.sameDocument = true');

    $page
        ->fill('email', $this->user->email)->fill('password', 'wrong')->keys('password', 'Enter')
        ->assertPresent('#email[aria-invalid="true"]')->assertValue('email', $this->user->email)->assertValue('password', '')
        ->fill('password', 'password')->keys('password', 'Enter')
        ->assertSee('Continue to Notes')->assertSee('Signed in as '.$this->user->email)->assertScript('window.sameDocument', true)->assertNoSmoke()
        ->press('Allow')->assertHostIs('localhost')->assertPathIs('/privacy')->assertQueryStringHas('code')->assertQueryStringHas('state');

    expect(Consent::count())->toBe(1);
});

it('lets someone answer again when something in between refuses Allow or Deny', function (string $button, int $status, string $message): void {
    Route::middleware('web')->match(['post', 'delete'], '/_test/refused', fn () => response('<h1>Refused by the web server</h1>', $status));
    $this->actingAs($this->user);

    $page = openStill(clientSignIn($this->user))->assertSee('Continue to Notes');
    $page->script("(() => { const open = XMLHttpRequest.prototype.open; XMLHttpRequest.prototype.open = function (method, url, ...rest) { XMLHttpRequest.prototype.open = open; return open.call(this, method, '/_test/refused', ...rest); }; })()");
    // The first answer is refused and explained; the second one arrives.
    $page->press($button)->assertSee($message)->assertDontSee('Processing…')
        ->press($button)->assertHostIs('localhost')->assertPathIs('/privacy');
})->with([
    ['Allow', 413, 'Aether could not accept this request.'],
    ['Deny', 502, 'Aether cannot complete this request right now.'],
]);

it('leads from the Allow page to the report page and back', function (): void {
    config(['app.contact_email' => 'help@aether.example']);
    $this->actingAs($this->user);

    openStill(clientSignIn($this->user))->assertSee('Continue to Notes')->click('Report this app')->assertPathIs('/report')
        ->assertSee('Report a problem')->assertPresent('a[href="mailto:help@aether.example"]')->assertNoSmoke()
        ->back()->assertSee('Continue to Notes')->press('Allow')->assertPathIs('/privacy')->assertQueryStringHas('code');
});

it('explains a refused app sign-in', function (): void {
    $this->actingAs($this->user);

    openStill('/oauth/authorize?client_id=unknown')->assertSee('Cannot continue')->click('Go to your Aether account')->assertPathIs('/overview');
});

it('signs in with a second step and returns to the app after Deny', function (): void {
    app(EnableTwoFactorAuthentication::class)($this->user);
    $this->user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $code = app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($this->user->two_factor_secret));

    openStill(clientSignIn($this->user))->fill('email', $this->user->email)->fill('password', 'password')->keys('password', 'Enter')
        ->assertSee('Verify your sign-in')->assertMissing('#recovery_code')
        // One link swaps the field, and the cursor follows to the new one.
        ->press('Lost your phone? Use a recovery code')->assertSee('Enter one of the recovery codes you saved.')
        ->assertMissing('#code')->assertScript('document.activeElement.id', 'recovery_code')
        ->fill('recovery_code', 'wrong-code')->press('Verify')->assertPresent('#recovery_code[aria-invalid="true"]')
        ->press('Use your authenticator app')->assertMissing('#recovery_code')->assertScript('document.activeElement.id', 'code')
        ->fill('code', $code)->press('Verify')->assertSee('Continue to Notes')->assertNoSmoke()
        ->press('Deny')->assertHostIs('localhost')->assertPathIs('/privacy')->assertQueryStringHas('error', 'access_denied');

    expect(Consent::count())->toBe(0);
});

it('asks before an app signs someone out of Aether, and returns to the app either way', function (string $button, bool $signedOut): void {
    $this->actingAs($this->user);
    $client = oauthClientFixture($this->user, true);
    $address = str_replace('127.0.0.1', 'localhost', ServerManager::instance()->http()->rewrite('/privacy'));
    $client->forceFill(['name' => 'Notes', 'verified_at' => now(), 'post_logout_redirect_uris' => [$address]])->save();

    openStill('/oauth/logout?'.http_build_query(['client_id' => $client->id, 'post_logout_redirect_uri' => $address, 'state' => 'mine']))
        ->assertSee('Notes asks if you want to sign out of Aether too.')->assertSee('Signed in as '.$this->user->email)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')->assertNoSmoke()->assertNoAccessibilityIssues()
        ->click($button)->assertHostIs('localhost')->assertPathIs('/privacy')->assertQueryStringHas('state', 'mine');

    expect(AuditLog::query()->where('event', 'logout')->exists())->toBe($signedOut);
})->with([['Sign out', true], ['Stay signed in', false]]);

it('says so when an app gives an address that Aether does not know', function (): void {
    $this->actingAs($this->user);
    openStill('/oauth/logout?post_logout_redirect_uri=https://unknown.example')->assertSee('An app asks if you want to sign out of Aether too.')
        ->assertSee('an address that Aether does not know')->press('Sign out')->assertPathIs('/')->assertNoSmoke();
    openStill('/oauth/logout')->assertSee('You are signed out')->click('Go to Aether')->assertPathIs('/');
});

it('shows nothing from the account after signing out and pressing Back', function (): void {
    $this->actingAs($this->user);

    $page = openStill('/overview')->assertSee('Good to see you, Maya.')->click('.sidebar__toggle[aria-controls="sidebar-settings"]')->click('Profile')->assertSee('Send confirmation link');
    $page->script('window.sameDocument = true');
    $page->click('.sidebar__sign-out')->assertPathIs('/')->assertSee('Sign in once.')->assertScript('window.sameDocument', true);
    foreach (range(1, 2) as $step) {
        $page->back()->assertPathIs('/login')->assertDontSee('Maya')->assertDontSee($this->user->email);
    }
    $page->assertNoSmoke();
});

it('asks the server again on Back, so a session that ended elsewhere shows nothing', function (): void {
    $this->actingAs($this->user);
    $page = openStill('/settings/profile')->assertSee('Send confirmation link')
        ->click('Overview')->assertPathIs('/overview');

    // The session expired, was revoked, or was signed out in another tab.
    auth()->forgetGuards();

    $page->back()->assertPathIs('/login')->assertSee('Use your Aether account to continue.')
        ->assertDontSee('Maya')->assertDontSee($this->user->email)->assertNoSmoke();
});

it('shows the person who is signed in now after Back', function (string $away, string $path): void {
    $this->actingAs($this->user);
    $page = openStill('/settings/profile')->assertSee($this->user->email)->click($away)->assertPathIs($path);

    // Somebody else signed in from another tab of this browser.
    $this->actingAs($other = User::factory()->create(['name' => 'Omar Aziz']));

    $page->back()->assertPathIs('/settings/profile')->assertSee($other->email)->assertDontSee($this->user->email)->assertNoSmoke();
})->with(['overview' => ['Overview', '/overview'], 'home page' => ['.sidebar .brand', '/']]);

it('continues at the heading and the old position after Back', function (): void {
    $this->actingAs($this->user);
    $page = openStill('/settings/profile')->resize(375, 500)->assertSee('Send confirmation link');
    // A font that arrives later moves the text a little, and the position with it.
    $page->script('document.fonts.ready.then(() => window.scrollTo(0, 200))');
    // Clicked by script, because a click by the test browser would scroll to the link first.
    $page->wait(0.5)->script('[...document.querySelectorAll("nav a")].find((link) => link.textContent.trim() === "Overview").click()');

    $page->assertPathIs('/overview')->back()->assertPathIs('/settings/profile')
        ->assertScript('document.activeElement.textContent', 'Profile')->assertScript('Math.round(window.scrollY)', 200)->assertNoSmoke();
});

it('shows why a form was refused, at the address of the form', function (): void {
    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['email' => $this->user->email, 'password' => 'wrong']);
    }

    openStill('/login')->fill('email', $this->user->email)->fill('password', 'wrong')->keys('password', 'Enter')
        ->assertSee('Too many requests')->assertPathIs('/login')->assertScript('document.activeElement.textContent', 'Too many requests')
        ->refresh()->assertSee('Use your Aether account to continue.');
});

it('shows a refused field only under the field, without a toast', function (): void {
    openStill('/login')->fill('email', $this->user->email)->fill('password', 'wrong')->keys('password', 'Enter')
        ->assertVisible('.field__error')->wait(0.5)->assertCount('.field__error', 1)->assertCount('.toast', 0)->assertNoSmoke();
});

it('explains in a toast what has no field on the page', function (): void {
    Route::middleware('web')->get('/_test/no-field', fn () => redirect('/overview')->withErrors(['elsewhere' => 'Has no field.']));
    $this->actingAs($this->user);

    openStill('/_test/no-field')->assertPathIs('/overview')->assertSeeIn('.toast', 'There is a problem.')
        ->assertSeeIn('.toast li', 'Has no field.')->assertNoSmoke();
});

it('keeps the form and explains when something in between refuses it', function (): void {
    // What a proxy or web server answers by itself, for example to a file that is too large.
    Route::middleware('web')->put('/_test/refused', fn () => response('<h1>Refused by the web server</h1>', 413));
    $this->actingAs($this->user);

    $page = openStill('/settings/profile')->fill('name', 'Typed name');
    $page->script("(() => { const send = XMLHttpRequest.prototype.open; XMLHttpRequest.prototype.open = function (method, url, ...rest) { return send.call(this, method === 'GET' ? method : 'PUT', method === 'GET' ? url : '/_test/refused', ...rest); }; })()");
    $page->keys('name', 'Enter')->assertSee('Aether could not accept this request. Check it and try again.')
        ->assertValue('name', 'Typed name')->assertDontSee('Refused by the web server');
});

it('shows nothing from the account after asking for its deletion and pressing Back', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null]);
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    openStill('/settings/profile')->assertSee('Send confirmation link')->navigate('/security/delete-account')
        ->click('.panel--danger .button')->type('confirm', $this->user->email)->click('.dialog [type=submit]')->assertPathIs('/login')
        ->back()->assertPathIs('/login')->assertDontSee('Maya')->assertDontSee($this->user->email)->assertNoSmoke();
    expect($this->user->fresh()->deletion_requested_at)->not->toBeNull();
});

it('keeps the registration form, except passwords, while the terms are read', function (): void {
    openStill('/register')->fill('name', 'New person')->fill('email', 'new@example.test')->fill('password', 'typed-password')
        ->click('terms of service')->assertPathIs('/terms')->back()->assertPathIs('/register')
        ->assertValue('name', 'New person')->assertValue('email', 'new@example.test')->assertValue('password', '')->assertNoSmoke();
});

it('has no top bar and leads home from the logo in the card', function (string $address, int $privacyLinks): void {
    openStill($address)->assertMissing('.site-header')->assertCount('a[href$="/privacy"]', $privacyLinks)
        ->click('.auth-card__home')->assertPathIs('/')->assertNoSmoke();
})->with(['sign in' => ['/login', 0], 'register' => ['/register', 1], 'reset link' => ['/forgot-password', 0]]);

it('asks for a reset link and starts again with an empty form', function (): void {
    openStill('/login')->click('Forgot password?')->assertSee('Send reset link')
        ->fill('email', $this->user->email)->press('Send reset link')
        ->assertSee('If an account matches this address, a password reset link will arrive shortly.')
        ->assertPathIs('/forgot-password')->assertValue('email', '')->assertNoSmoke();
});

it('shows a problem on the page with the form, also after pressing Back', function (): void {
    openStill('/login')->click('Create an account')->assertSee('One account for the applications you trust.')
        ->click('.auth-card p a')->assertSee('Use your Aether account to continue.')
        ->back()->assertSee('One account for the applications you trust.')
        ->fill('name', 'New person')->fill('email', 'new@example.test')->fill('password', 'typed-password')
        ->fill('password_confirmation', 'different-password')->check('terms')->press('.auth-card form .button')
        ->assertPresent('#password[aria-invalid="true"]')->assertPathIs('/register')->assertValue('email', 'new@example.test')
        ->assertNoSmoke();
});

it('says under the terms box that they must be accepted', function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    $page = openStill('/register')->fill('name', 'New person')->fill('email', 'new@example.test')
        ->fill('password', 'New-Password-42!')->fill('password_confirmation', 'New-Password-42!');
    // The browser normally stops the form here; the server's answer has to have a place too.
    $page->script('document.querySelector("[name=terms]").required = false');
    $page->press('Create account')->assertPresent('#terms-error')->assertNoSmoke();
});

it('shows a typed password on request, and hides it again when the form is sent', function (): void {
    $page = openStill('/login')->fill('email', $this->user->email)->fill('password', 'wrong')
        ->assertAttribute('#password', 'type', 'password')
        ->click('[aria-label="Show password"]')
        ->assertAttribute('#password', 'type', 'text')->assertValue('#password', 'wrong')
        // A spelling check can send what it reads to the maker of the browser.
        ->assertAttribute('#password', 'spellcheck', 'false')->assertAttribute('#password', 'autocapitalize', 'none')
        ->click('[aria-label="Hide password"]')->assertAttribute('#password', 'type', 'password')
        ->click('[aria-label="Show password"]')->keys('password', 'Enter')
        ->assertPresent('#email[aria-invalid="true"]')->assertAttribute('#password', 'type', 'password');

    expect(auth()->check())->toBeFalse();
    $page->assertNoSmoke();
});

it('gives every password field its own button', function (): void {
    $this->actingAs($this->user);

    openStill('/settings/profile')
        ->assertCount('input[type="password"]', 4)->assertCount('.field__control button', 4)
        ->click('[aria-label="Show new password"]')
        ->assertAttribute('#password', 'type', 'text')->assertAttribute('#password_confirmation', 'type', 'password');
});
