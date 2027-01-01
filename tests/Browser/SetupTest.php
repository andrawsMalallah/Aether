<?php

use App\Models\User;
use App\Services\Authentication\TwoFactorProof;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['session.driver' => 'database', 'session.connection' => null]);
    Notification::fake();
});

it('hands the first administrator to a real person', function (): void {
    config(['admin.name' => 'First Administrator', 'admin.email' => 'temporary@example.test', 'admin.password' => 'Temporary-Pass-42!']);
    $this->seed(AdminSeeder::class);
    $administrator = User::sole();

    $page = openStill('/admin/users')->assertPathIs('/login')->fill('email', 'temporary@example.test')->fill('password', 'Temporary-Pass-42!')->keys('password', 'Enter')
        ->assertPathIs('/setup/account')->assertSee('Make this account yours')->assertNoSmoke()
        ->fill('current_password', 'Temporary-Pass-42!')->fill('email', 'owner@example.test')
        ->fill('password', 'Own-Password-42!')->fill('password_confirmation', 'different')->press('Save and continue')
        ->assertPresent('#password[aria-invalid="true"]')->assertValue('email', 'owner@example.test')->assertValue('current_password', '')
        ->fill('current_password', 'Temporary-Pass-42!')->fill('password', 'Own-Password-42!')->fill('password_confirmation', 'Own-Password-42!')->press('Save and continue')
        ->assertPathIs('/email/verify')->assertSee('owner@example.test')->assertNoSmoke();

    $page->navigate(URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['user' => $administrator->id, 'hash' => sha1('owner@example.test')]))
        ->assertSee('Your new email address has been confirmed.');
    // The test server keeps the person it loaded before the change. A real one loads them for every request.
    auth()->forgetGuards();
    $page->navigate('/admin/users')->assertPathIs('/setup/two-factor')->assertSee('Protect your account')
        ->press('Set up two-factor authentication')->assertPresent('.qr svg')->assertNoSmoke();
    $key = $page->script('document.querySelector(".setup-key code").textContent');
    $page->fill('code', '000000')->press('Confirm setup')->assertPresent('#code[aria-invalid="true"]')
        ->fill('code', app(Google2FA::class)->getCurrentOtp($key))->press('Confirm setup')
        ->assertSee('Save your recovery codes')->assertCount('.recovery-codes li', 8)->assertNoSmoke()
        ->assertScript("getComputedStyle(document.querySelector('.auth-card .alert')).textAlign", 'left');
    expect(savedPage($page))->toContain('setup/TwoFactor')->not->toContain($page->script('document.querySelector(".recovery-codes code").textContent'));

    $page->click('Continue')->assertPathIs('/overview')->assertSee('Administration')->assertDontSee('My apps')->assertDontSee('Connected apps')->assertNoSmoke();
    expect($administrator->fresh()->canAccessAdministration())->toBeTrue()->and($administrator->fresh()->email)->toBe('owner@example.test');
});

it('lets an administrator go on when their recovery codes got lost on the way', function (): void {
    $administrator = administratorFixture();
    $this->actingAs($administrator)->withSession(['show_recovery_codes' => true, 'auth.password_confirmed_at' => now()->timestamp, TwoFactorProof::SESSION_KEY => $administrator->id]);
    $lost = false;
    Event::listen(RequestHandled::class, function (RequestHandled $event) use (&$lost): void {
        if (! $lost && $event->request->routeIs('account.two-factor.reveal')) {
            $lost = true;
            $event->response->setStatusCode(503);
        }
    });

    openStill('/setup/two-factor')->press('Try again')->assertSee('can no longer be shown')->assertMissing('.recovery-codes')
        ->click('Continue')->assertPathIs('/overview')->assertSee('Administration');
});

it('keeps the same space between all buttons at the bottom of the card', function (Closure $account, string $address): void {
    $this->actingAs($account())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $gaps = <<<'JS'
        (() => {
            const boxes = [...document.querySelectorAll('.auth-card .button--full')].map((button) => button.getBoundingClientRect());
            return boxes.slice(1).map((box, index) => Math.round(box.top - boxes[index].bottom));
        })()
        JS;

    $page = openStill($address)->assertPathIs($address)->assertPresent('.auth-card .button--full');
    foreach ([[1280, 900], [390, 844]] as [$width, $height]) {
        $found = $page->resize($width, $height)->script($gaps);
        expect($found)->not->toBeEmpty()->each->toBe(18);
    }
})->with([
    'first sign-in' => [fn () => User::factory()->needsFirstSignIn()->create(['is_admin' => true, 'must_change_email' => true]), '/setup/account'],
    'verify email' => [fn () => User::factory()->pendingEmail('new@example.test')->create(), '/email/verify'],
    'two-factor' => [fn () => User::factory()->create(['is_admin' => true]), '/setup/two-factor'],
]);

it('shares the width between Confirm and Cancel, without a sentence above the QR code', function (): void {
    $administrator = User::factory()->create(['is_admin' => true]);
    app(EnableTwoFactorAuthentication::class)($administrator);
    $this->actingAs($administrator)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $widths = <<<'JS'
        (() => {
            const row = document.querySelector('.actions--pair');
            const boxes = [...row.querySelectorAll('.button')].map((button) => button.getBoundingClientRect());
            return { sameRow: boxes[0].top === boxes[1].top, difference: Math.round(boxes[0].width - boxes[1].width), unused: Math.round(row.getBoundingClientRect().right - boxes[1].right) };
        })()
        JS;

    $page = openStill('/setup/two-factor')->assertPresent('.qr svg')->assertMissing('.auth-card__description');
    foreach ([[1280, 900], [390, 844]] as [$width, $height]) {
        expect($page->resize($width, $height)->script($widths))->toBe(['sameRow' => true, 'difference' => 0, 'unused' => 0]);
    }
});

it('lets a person correct a mistyped address, and cancel a change', function (): void {
    $this->actingAs(User::factory()->unverified()->create(['email' => 'mistyped@example.test']));
    openStill('/overview')->assertPathIs('/email/verify')->assertSee('mistyped@example.test')->assertDontSee('Cancel email change')
        ->press('Correct email')->assertScript('document.activeElement.id', 'email')
        ->fill('email', 'right@example.test')->fill('current_password', 'password')->press('Save and send a link')
        ->assertSee('right@example.test')->assertSee('Correct email')->assertNoSmoke();
});

it('prepares an account for someone else, and deletes it again', function (): void {
    $this->actingAs(administratorFixture())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    openStill('/admin/users')->click('Create account')->assertPathIs('/admin/users/create')
        ->select('type', 'admin')->assertSee('they have no apps and cannot sign in to any')
        ->fill('name', 'Sara Haddad')->fill('email', 'sara@example.test')->fill('password', 'Temporary-Pass-42!')->fill('password_confirmation', 'Temporary-Pass-42!')
        ->press('Create account')->assertSee('give them the temporary password yourself')->assertSee('Sara Haddad')->assertSee('Administrator')
        ->press('Delete account')->fill('confirm', 'Sara Haddad')->click('.dialog [type=submit]')
        ->assertPathIs('/admin/users')->assertSee('Account deleted.')->assertDontSee('Sara Haddad')->assertNoSmoke();
});

it('moves an administrator to another phone', function (): void {
    $administrator = administratorFixture();
    $this->actingAs($administrator)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $page = openStill('/security/2fa')->assertDontSee('Turn off')->press('Use another phone')->assertPresent('.qr svg')->assertSee('The old one keeps working')
        ->press('Cancel')->assertSee('Your old phone still works.')->assertMissing('.qr')
        ->press('Use another phone')->assertPresent('.qr svg');
    $key = $page->script('document.querySelector(".setup-key code").textContent');
    $page->fill('code', app(Google2FA::class)->getCurrentOtp($key))->press('Confirm setup')
        ->assertSee('Save your recovery codes')->assertCount('.recovery-codes li', 8)->assertMissing('.qr')->assertNoSmoke();
    expect($administrator->fresh()->two_factor_replacement_secret)->toBeNull();
});

it('tells an administrator why an app is closed to them, and signs them out', function (): void {
    $this->actingAs(administratorFixture());
    openStill(oauthAuthorizeUrl(oauthParameters(oauthClientFixture(), 'profile')))->assertSee('Use another account')
        ->press('Sign out')->assertPathIs('/');
    $this->assertGuest();
});
