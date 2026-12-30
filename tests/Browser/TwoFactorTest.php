<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
});

it('sets up two-factor authentication and forgets the recovery codes after leaving', function (): void {
    $page = openStill('/security/2fa')->assertSee('Set up two-factor authentication');
    $page->script('window.sameDocument = true');
    $page->press('Set up two-factor authentication')->assertPresent('.qr svg')->assertPresent('.setup-key [aria-label="Copy setup key"]');
    $key = $page->script('document.querySelector(".setup-key code").textContent');

    expect(savedPage($page))->not->toContain($key);
    $page->fill('code', '000000')->press('Confirm setup')->assertPresent('#code[aria-invalid="true"]')->assertPresent('.qr svg');
    $page->fill('code', app(Google2FA::class)->getCurrentOtp($key))->press('Confirm setup')
        ->assertSee('Save your recovery codes')->assertScript('window.sameDocument', true);
    $recoveryCode = $page->script('document.querySelector(".recovery-codes code").textContent');
    expect($recoveryCode)->toBeString()->not->toBeEmpty()
        ->and(savedPage($page))->toContain('security/TwoFactor')->not->toContain($recoveryCode);

    $page->click('.sidebar__toggle[aria-controls="sidebar-settings"]')->click('Profile')->assertSee('Send confirmation link')->back()
        ->assertSee('New codes')->assertDontSee('Save your recovery codes');
    // Each copy is first shown to be of this page, so that the absence of the secrets means something.
    foreach (['two-factor-title' => $page->script('document.documentElement.outerHTML'), 'security/TwoFactor' => savedPage($page)] as $proof => $kept) {
        expect($kept)->toContain($proof)->not->toContain($recoveryCode)->not->toContain($key);
    }
    $page->assertNoSmoke();
});

it('offers another try when the secret could not be fetched', function (): void {
    $page = openStill('/security/2fa')->assertSee('Set up two-factor authentication');
    $page->script("(() => { const send = XMLHttpRequest.prototype.open; window.restoreRequests = () => { XMLHttpRequest.prototype.open = send; }; XMLHttpRequest.prototype.open = function (method, url, ...rest) { return send.call(this, method, String(url).endsWith('/reveal') ? '/no-such-page' : url, ...rest); }; })()");
    $page->press('Set up two-factor authentication')->assertSee('These details could not be loaded.')->assertMissing('.qr');

    $page->script('window.restoreRequests()');
    $page->press('Try again')->assertPresent('.qr svg')->assertDontSee('These details could not be loaded.');
});

it('shows a pending setup again after leaving and coming back', function (): void {
    $page = openStill('/security/2fa')->press('Set up two-factor authentication')->assertPresent('.qr svg')
        ->click('.sidebar__toggle[aria-controls="sidebar-settings"]')->click('Profile')->assertSee('Send confirmation link')->assertMissing('.qr');

    $page->back()->assertPathIs('/security/2fa')->assertPresent('.qr svg')->assertNoSmoke();
});

it('keeps the two buttons side by side on a small phone', function (bool $enabled): void {
    app(EnableTwoFactorAuthentication::class)($this->user);
    $this->user->forceFill(['two_factor_confirmed_at' => $enabled ? now() : null])->save();

    openStill('/security/2fa')->resize(320, 800)->assertSee($enabled ? 'Turn off' : 'Confirm setup')
        ->assertScript('new Set([...document.querySelectorAll(".actions--pair > *")].map((item) => Math.round(item.getBoundingClientRect().top))).size', 1)
        ->assertScript('(() => { const row = document.querySelector(".actions--pair"); return row.scrollWidth <= row.clientWidth; })()');
})->with(['setup' => false, 'enabled' => true]);

it('lets the code field and the line fill the card', function (): void {
    app(EnableTwoFactorAuthentication::class)($this->user);
    $page = openStill('/security/2fa')->resize(1280, 900)->assertPresent('.qr svg');

    $gaps = $page->script('(() => { const edge = document.querySelector(".panel__header").getBoundingClientRect().right; return ["#code", ".setup-key"].map((part) => Math.round(edge - document.querySelector(part).getBoundingClientRect().right)); })()');
    expect($gaps)->toEqual([0, 0]);
});

it('cancels a pending setup', function (): void {
    openStill('/security/2fa')->press('Set up two-factor authentication')->assertPresent('.qr svg')
        ->press('Cancel')->assertPresent('#two-factor-title')->assertSee('Set up two-factor authentication')->assertMissing('.qr')->assertNoSmoke();

    expect($this->user->fresh()->two_factor_secret)->toBeNull();
});

it('asks before replacing recovery codes and for typed text before turning two-factor off', function (): void {
    app(EnableTwoFactorAuthentication::class)($this->user);
    $this->user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $codes = $this->user->recoveryCodes();

    $page = openStill('/security/2fa')->press('New codes')->assertSee('Your current recovery codes stop working.')
        // The safe answer has the focus, so a hurried Enter changes nothing.
        ->assertScript('document.activeElement.textContent.trim()', 'Cancel')->assertMissing('.dialog input')
        ->click('.dialog [type=submit]')->assertSee('Save your recovery codes');
    expect($this->user->fresh()->recoveryCodes())->not->toBe($codes);

    $page->press('Turn off')->assertSee('Your password alone will be enough to sign in')
        ->type('confirm', 'turn off')->click('.dialog [type=submit]')
        ->assertSee('Two-factor authentication is disabled.')->assertNoSmoke();
    expect($this->user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});
