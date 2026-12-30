<?php

use App\Models\Consent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

function authenticatorCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret));
}

it('requires authentication verification and fresh password confirmation', function (): void {
    $this->get('/security/2fa')->assertRedirect('/login');
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->get('/security/2fa')->assertRedirect('/email/verify');
    $user->markEmailAsVerified();
    $this->get('/security/2fa')->assertRedirect('/confirm-password');
    $this->post('/confirm-password', ['password' => []])->assertSessionHasErrors('password');
    $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post('/confirm-password', ['password' => 'password'])->assertRedirect('/security/2fa');
    $this->get('/security/2fa')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->travel(1799)->seconds();
    $this->get('/security/2fa')->assertOk();
    $this->travel(2)->seconds();
    $this->post('/security/2fa')->assertRedirect('/confirm-password');
    expect($user->fresh()->two_factor_secret)->toBeNull();
});

it('confirms setup before requiring TOTP and displays recovery codes only once', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa')->assertRedirect('/security/2fa');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    expect($user->fresh()->two_factor_secret)->not->toBe($secret);
    expect($user->fresh()->toArray())->not->toHaveKeys(['two_factor_secret', 'two_factor_recovery_codes']);
    expect($this->postJson(route('account.two-factor.reveal'))->assertOk()->json('setup.qrSvg'))->toContain('<svg');
    $this->post('/security/2fa/confirm', ['code' => ['invalid']])->assertSessionHasErrors('code');
    $wrongCode = authenticatorCode($user) === '000000' ? '999999' : '000000';
    $this->post('/security/2fa/confirm', ['code' => $wrongCode])->assertSessionHasErrors('code');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    $this->post('/security/2fa/confirm', ['code' => authenticatorCode($user)])->assertRedirect('/security/2fa');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $recoveryCode = $user->fresh()->recoveryCodes()[0];
    assertPageLacks($this->get('/security/2fa'), $recoveryCode, $secret);
    expect($this->postJson(route('account.two-factor.reveal'))->assertOk()->assertJsonMissingPath('setup')->json('recoveryCodes'))->toContain($recoveryCode);
    $this->postJson(route('account.two-factor.reveal'))->assertOk()->assertExactJson(['recoveryCodes' => []]);
    $this->post('/security/2fa/confirm', ['code' => authenticatorCode($user)])->assertStatus(409);
    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->get('/settings/profile')->assertRedirect('/login');
    $this->get('/two-factor-challenge')->assertOk();
    // Use the next accepted time step: the setup code has already been consumed.
    $engine = app(Google2FA::class);
    $nextCode = $engine->oathTotp($secret, $engine->getTimestamp() + 1);
    $this->post('/two-factor-challenge', ['code' => $nextCode])->assertRedirect('/settings/profile');
    $this->assertAuthenticatedAs($user);
});

it('allows ordinary login while setup is unconfirmed and cancellation removes credentials', function (): void {
    $user = User::factory()->create();
    app(EnableTwoFactorAuthentication::class)($user);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/overview');
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->delete('/security/2fa')->assertRedirect('/security/2fa');
    expect($user->fresh()->two_factor_secret)->toBeNull()
        ->and($user->fresh()->two_factor_recovery_codes)->toBeNull()
        ->and($user->fresh()->two_factor_confirmed_at)->toBeNull();
});

it('consumes recovery codes and invalidates previous codes after regeneration', function (): void {
    $user = User::factory()->create();
    app(EnableTwoFactorAuthentication::class)($user);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $oldCode = $user->recoveryCodes()[0];
    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);
    $this->post('/two-factor-challenge', ['recovery_code' => $oldCode])->assertRedirect('/overview');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->recoveryCodes())->not->toContain($oldCode);
    expect($user->fresh()->remember_token)->not->toBeNull();
    $remainingCode = $user->fresh()->recoveryCodes()[0];
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->post('/security/2fa/recovery-codes')->assertRedirect('/security/2fa');
    expect($user->fresh()->recoveryCodes())->not->toContain($remainingCode);
    $newCode = $user->fresh()->recoveryCodes()[0];
    assertPageLacks($this->get('/security/2fa'), $newCode);
    expect($this->postJson(route('account.two-factor.reveal'))->assertOk()->json('recoveryCodes'))->toContain($newCode);
    $this->postJson(route('account.two-factor.reveal'))->assertOk()->assertExactJson(['recoveryCodes' => []]);
    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => $oldCode])->assertSessionHasErrors('recovery_code');
    $this->post('/two-factor-challenge', ['recovery_code' => $remainingCode])->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
    $this->post('/two-factor-challenge', ['recovery_code' => $newCode])->assertRedirect('/overview');
});

it('limits challenge attempts across fresh sessions for the same account', function (): void {
    $user = User::factory()->create();
    app(EnableTwoFactorAuthentication::class)($user);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/two-factor-challenge', ['code' => 'invalid'])->assertSessionHasErrors('code');
    }
    $this->withSession(['login.id' => $user->id])->post('/two-factor-challenge', ['recovery_code' => $user->recoveryCodes()[0]])->assertTooManyRequests();
    $this->travel(61)->seconds();
    $this->post('/two-factor-challenge', ['recovery_code' => $user->recoveryCodes()[0]])->assertRedirect('/overview');
});

it('does not allow challenges without a password login', function (): void {
    $this->get('/two-factor-challenge')->assertRedirect('/login');
    $this->post('/two-factor-challenge', ['code' => []])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('rejects and limits incorrect TOTP setup without flashing the code', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa');
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/security/2fa/confirm', ['code' => 'invalid'])
            ->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code');
    }
    $this->post('/security/2fa/confirm', ['code' => authenticatorCode($user)])->assertTooManyRequests();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

it('disables confirmed 2FA and rejects regeneration without confirmed setup', function (): void {
    $user = User::factory()->create();
    app(EnableTwoFactorAuthentication::class)($user);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa/recovery-codes')->assertStatus(409);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->delete('/security/2fa')->assertRedirect('/security/2fa');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and($user->fresh()->two_factor_secret)->toBeNull()
        ->and($user->fresh()->two_factor_recovery_codes)->toBeNull();
    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/overview');
});

it('rate limits password confirmation', function (): void {
    $this->actingAs(User::factory()->create());
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
    }
    $this->post('/confirm-password', ['password' => 'password'])->assertTooManyRequests();
});

it('protects every settings mutation with password confirmation', function (string $method, string $path): void {
    $user = User::factory()->create();
    $this->actingAs($user)->call($method, $path)->assertRedirect('/confirm-password');
    expect($user->fresh()->two_factor_secret)->toBeNull();
})->with([
    ['POST', '/security/2fa'], ['POST', '/security/2fa/confirm'],
    ['POST', '/security/2fa/recovery-codes'], ['POST', '/security/2fa/reveal'], ['DELETE', '/security/2fa'],
]);

it('hands out the setup key only on request and never as page data', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa', [], inertiaHeaders())->assertRedirect('/security/2fa');
    $key = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);

    $page = $this->get('/security/2fa', inertiaHeaders())->assertOk()->assertJsonPath('props.setupPending', true)
        ->assertJsonPath('flash.status', 'Scan the QR code, then enter a code to finish setup.');
    expect($page->getContent())->not->toContain($key);
    $this->postJson(route('account.two-factor.reveal'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('setup.key', $key)->assertJsonMissingPath('recoveryCodes');
});

it('keeps recovery codes ready until the page has asked for them once', function (): void {
    $user = User::factory()->create();
    app(EnableTwoFactorAuthentication::class)($user);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa/recovery-codes', [], inertiaHeaders())->assertRedirect('/security/2fa');

    $this->get('/security/2fa', inertiaHeaders('outdated-version'))->assertStatus(409);
    $page = $this->get('/security/2fa', inertiaHeaders())->assertOk()->assertJsonPath('props.recoveryCodesReady', true);
    assertPageLacks($page, $user->fresh()->recoveryCodes()[0]);
    $this->postJson(route('account.two-factor.reveal'))->assertOk()->assertExactJson(['recoveryCodes' => $user->fresh()->recoveryCodes()]);
    $this->get('/security/2fa', inertiaHeaders())->assertJsonPath('props.recoveryCodesReady', false);
});

it('never writes setup secrets to the session', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa');
    $key = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
    $this->postJson(route('account.two-factor.reveal'))->assertOk()->assertJsonPath('setup.key', $key);
    expect(json_encode(session()->all()))->not->toContain($key);

    $this->post('/security/2fa/confirm', ['code' => authenticatorCode($user)])->assertRedirect('/security/2fa');
    $recoveryCode = $user->fresh()->recoveryCodes()[0];
    expect(json_encode(session()->all()))->not->toContain($recoveryCode);
    $this->postJson(route('account.two-factor.reveal'))->assertOk();
    expect(json_encode(session()->all()))->not->toContain($recoveryCode);
});

it('reveals nothing without two-factor authentication and needs a fresh password', function (): void {
    $this->postJson(route('account.two-factor.reveal'))->assertUnauthorized();
    $this->actingAs(User::factory()->create())->postJson(route('account.two-factor.reveal'))->assertStatus(423);
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->postJson(route('account.two-factor.reveal'))->assertOk()->assertExactJson([]);
});

it('returns a wrong setup code to the form', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa');
    $this->post('/security/2fa/confirm', ['code' => 'invalid'], inertiaHeaders())->assertRedirect('/security/2fa');

    expect(inertiaProps($this->get('/security/2fa', inertiaHeaders())->assertOk())['errors'])->toHaveKey('code');
});

it('returns to the requested page after confirming the password', function (): void {
    $this->actingAs(User::factory()->create())->get('/security/data', inertiaHeaders())->assertRedirect('/confirm-password');
    $this->get('/confirm-password', inertiaHeaders())->assertJsonPath('props.validMinutes', 30);
    $this->post('/confirm-password', ['password' => 'password'], inertiaHeaders())->assertRedirect('/security/data')->assertSessionMissing('status');
});

it('returns to the page of an interrupted action and says it still has to be done', function (string $page, string $action): void {
    $user = User::factory()->create(['is_developer' => true]);
    $consent = Consent::create(['user_id' => $user->id, 'client_id' => oauthClientFixture($user, true)->id, 'scopes' => ['openid'], 'granted_at' => now()]);
    [$page, $action] = str_replace(['{consent}', '{client}'], [(string) $consent->id, $consent->client_id], [$page, $action]);
    $this->actingAs($user)->post($action, ['confirm' => true], [...inertiaHeaders(), 'X-Aether-Page' => $page])->assertRedirect('/confirm-password');
    $this->post('/confirm-password', ['password' => 'password'], inertiaHeaders())->assertRedirect($page)
        ->assertSessionHas('status', 'Password confirmed. Nothing has changed yet: choose the action again to finish.');
})->with([
    'sessions' => ['/security/sessions?page=2', '/security/sessions/revoke-others'],
    'connected apps' => ['/security/connected-apps', '/security/connected-apps/{consent}/disconnect'],
    'app page' => ['/developer/apps/{client}', '/developer/apps/{client}/delete'],
]);
