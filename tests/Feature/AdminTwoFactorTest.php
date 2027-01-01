<?php

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Services\Authentication\TwoFactorProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['session.driver' => 'database', 'session.connection' => null]);
    Notification::fake();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

/** The code an authenticator app shows for a secret that is stored encrypted. */
function codeForSecret(?string $encryptedSecret): string
{
    return app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($encryptedSecret));
}

function wrongCodeForSecret(?string $encryptedSecret): string
{
    return codeForSecret($encryptedSecret) === '000000' ? '999999' : '000000';
}

describe('setting it up for the first time', function (): void {
    beforeEach(function (): void {
        // What the person asked for before the gate sent them here.
        $this->actingAs($this->admin)->get('/admin/apps')->assertRedirect('/setup/two-factor');
        $this->get('/setup/two-factor')->assertRedirect('/confirm-password');
        $this->post('/confirm-password', ['password' => 'password'])->assertRedirect('/setup/two-factor');
    });

    it('shows the setup, then the recovery codes, then Overview', function (): void {
        $this->get('/setup/two-factor')->assertInertia(fn (Assert $page) => $page->component('setup/TwoFactor')
            ->where('twoFactorEnabled', false)->where('setupPending', false)->where('recoveryCodesReady', false));
        $this->post('/security/2fa')->assertRedirect('/setup/two-factor');
        $this->get('/setup/two-factor')->assertInertia(fn (Assert $page) => $page->where('setupPending', true));
        $this->postJson('/security/2fa/reveal')->assertOk()->assertJsonStructure(['setup' => ['qrSvg', 'key']]);

        $secret = $this->admin->fresh()->two_factor_secret;
        $this->post('/security/2fa/confirm', ['code' => 'letters'])->assertRedirect('/setup/two-factor')->assertSessionHasErrors('code');
        $this->post('/security/2fa/confirm', ['code' => wrongCodeForSecret($secret)])->assertRedirect('/setup/two-factor')->assertSessionHasErrors('code');
        $this->post('/security/2fa/confirm', ['code' => codeForSecret($secret)])->assertRedirect('/setup/two-factor');

        $this->get('/setup/two-factor')->assertInertia(fn (Assert $page) => $page->component('setup/TwoFactor')
            ->where('twoFactorEnabled', true)->where('recoveryCodesReady', true));
        $this->postJson('/security/2fa/reveal')->assertJsonCount(8, 'recoveryCodes');
        $this->get('/admin/apps')->assertOk();
        // Seen once: opening the page again only goes on, and not to the page they asked for at first.
        $this->get('/setup/two-factor')->assertRedirect('/overview');
    });

    it('can start over', function (): void {
        $this->post('/security/2fa');
        $this->delete('/security/2fa')->assertRedirect('/setup/two-factor');
        expect($this->admin->fresh()->two_factor_secret)->toBeNull();
    });
});

it('has no setup page for an account that is finished', function (): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get('/setup/two-factor')->assertRedirect('/overview');
});

describe('an administrator who uses it', function (): void {
    beforeEach(function (): void {
        app(EnableTwoFactorAuthentication::class)($this->admin);
        $this->admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->oldSecret = $this->admin->fresh()->two_factor_secret;
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => now()->timestamp, TwoFactorProof::SESSION_KEY => $this->admin->id]);
    });

    it('cannot turn it off', function (): void {
        $this->delete('/security/2fa')->assertForbidden();
        expect($this->admin->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
        $this->get('/security/2fa')->assertInertia(fn (Assert $page) => $page->where('mustKeepTwoFactor', true));
    });

    it('moves to another phone', function (): void {
        DB::table('sessions')->insert(['id' => 'another-session', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $oldRecoveryCodes = $this->admin->fresh()->recoveryCodes();

        $this->post('/security/2fa/replace')->assertRedirect('/security/2fa');
        $waiting = $this->admin->fresh()->two_factor_replacement_secret;
        $key = Fortify::currentEncrypter()->decrypt($waiting);
        expect($waiting)->not->toBe($key)->and($this->admin->fresh()->two_factor_secret)->toBe($this->oldSecret);
        assertPageLacks($this->get('/security/2fa')->assertInertia(fn (Assert $page) => $page->where('twoFactorEnabled', true)->where('setupPending', true)), $key);
        expect($this->postJson('/security/2fa/reveal')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('setup.key'))->toBe($key);

        $this->post('/security/2fa/replace/confirm', ['code' => codeForSecret($waiting)])->assertRedirect('/security/2fa');
        $changed = $this->admin->fresh();
        expect(Fortify::currentEncrypter()->decrypt($changed->two_factor_secret))->toBe($key)
            ->and($changed->two_factor_replacement_secret)->toBeNull()
            ->and($changed->hasEnabledTwoFactorAuthentication())->toBeTrue()
            ->and(array_intersect($changed->recoveryCodes(), $oldRecoveryCodes))->toBe([])
            ->and(DB::table('sessions')->where('id', 'another-session')->exists())->toBeFalse()
            ->and(AuditLog::where('event', OAuthAuditEvent::TwoFactorReplaced)->sole()->user_id)->toBe($this->admin->id);
        expect($this->postJson('/security/2fa/reveal')->assertJsonMissingPath('setup')->json('recoveryCodes'))->toBe($changed->recoveryCodes());
        Notification::assertSentToTimes($this->admin, AccountSecurityChanged::class, 1);
        Notification::assertSentTo($this->admin, AccountSecurityChanged::class, fn (AccountSecurityChanged $notice): bool => $notice->change === AccountChange::TwoFactorReplaced);
    });

    it('keeps the old phone after a wrong code, or after cancelling', function (): void {
        $this->post('/security/2fa/replace');
        $recoveryCodes = $this->admin->fresh()->two_factor_recovery_codes;
        $waiting = $this->admin->fresh()->two_factor_replacement_secret;
        foreach (['letters', wrongCodeForSecret($waiting)] as $code) {
            $this->post('/security/2fa/replace/confirm', ['code' => $code])->assertRedirect('/security/2fa')->assertSessionHasErrors('code');
        }
        expect($this->admin->fresh())->two_factor_secret->toBe($this->oldSecret)->two_factor_recovery_codes->toBe($recoveryCodes)
            ->two_factor_replacement_secret->toBe($waiting);

        $this->delete('/security/2fa/replace')->assertRedirect('/security/2fa');
        expect($this->admin->fresh())->two_factor_secret->toBe($this->oldSecret)->two_factor_replacement_secret->toBeNull();
        $this->post('/security/2fa/replace/confirm', ['code' => codeForSecret($waiting)])->assertStatus(409);
        Notification::assertNothingSent();
    });

    it('asks for the old phone first, in a session that never used it', function (): void {
        $this->post('/security/2fa/replace');
        $this->withSession([TwoFactorProof::SESSION_KEY => null]);
        $waiting = $this->admin->fresh()->two_factor_replacement_secret;
        $recoveryCodes = $this->admin->fresh()->two_factor_recovery_codes;

        $this->get('/security/2fa')->assertInertia(fn (Assert $page) => $page->where('setupPending', false));
        $this->postJson('/security/2fa/reveal')->assertForbidden();
        $this->post('/security/2fa/replace')->assertRedirect('/confirm-two-factor');
        $this->post('/security/2fa/replace/confirm', ['code' => codeForSecret($waiting)])->assertRedirect('/confirm-two-factor');
        $this->post('/security/2fa/recovery-codes')->assertRedirect('/confirm-two-factor');
        expect($this->admin->fresh())->two_factor_secret->toBe($this->oldSecret)->two_factor_replacement_secret->toBe($waiting)
            ->two_factor_recovery_codes->toBe($recoveryCodes);
    });

    it('asks for the password first', function (): void {
        $this->withSession(['auth.password_confirmed_at' => 0]);
        $this->post('/security/2fa/replace')->assertRedirect('/confirm-password');
        $this->post('/security/2fa/replace/confirm', ['code' => '123456'])->assertRedirect('/confirm-password');
        expect($this->admin->fresh()->two_factor_replacement_secret)->toBeNull();
    });
});

it('offers other people to turn it off, not to replace it', function (): void {
    $person = User::factory()->create()->fresh();
    app(EnableTwoFactorAuthentication::class)($person);
    $person->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($person)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $this->get('/security/2fa')->assertInertia(fn (Assert $page) => $page->where('mustKeepTwoFactor', false));
    $this->post('/security/2fa/replace')->assertForbidden();
    $this->delete('/security/2fa')->assertRedirect('/security/2fa');
    expect($person->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

it('forgets a phone that was never confirmed when the server turns two-factor off', function (): void {
    app(EnableTwoFactorAuthentication::class)($this->admin);
    $this->admin->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_replacement_secret' => 'waiting'])->save();
    $this->artisan('account:turn-off-two-factor', ['email' => $this->admin->email])
        ->expectsConfirmation("Turn off two-factor authentication for {$this->admin->email}?", 'yes')->assertSuccessful();
    expect($this->admin->fresh())->two_factor_secret->toBeNull()->two_factor_replacement_secret->toBeNull();
});
