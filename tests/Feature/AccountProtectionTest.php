<?php

use App\Enums\AccountChange;
use App\Enums\ApplicationChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Notifications\ApplicationSecurityChanged;
use App\Services\Authentication\TwoFactorProof;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->owner = User::factory()->create(['is_developer' => true]);
});

/** The code the person's authenticator app shows, or the next one when this one was already used. */
function currentCode(User $user, int $stepsAhead = 0): string
{
    $engine = app(Google2FA::class);

    return $engine->oathTotp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret), $engine->getTimestamp() + $stepsAhead);
}

function turnOnTwoFactor(User $user): User
{
    app(EnableTwoFactorAuthentication::class)($user);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();

    return $user;
}

/** @return array{email: string, token: string, password: string, password_confirmation: string} */
function resetForm(User $user): array
{
    return ['email' => $user->email, 'token' => Password::broker()->createToken($user), 'password' => 'Reset-Password-42!', 'password_confirmation' => 'Reset-Password-42!'];
}

function otherSession(User $user): string
{
    DB::table('sessions')->insert(['id' => 'other-session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    return 'other-session-'.$user->id;
}

function assertToldAbout(User $user, AccountChange $change): void
{
    Notification::assertSentTo($user, AccountSecurityChanged::class, fn (AccountSecurityChanged $notice): bool => $notice->change === $change
        && $notice instanceof ShouldBeEncrypted && $notice->afterCommit);
}

it('disconnects every app of the person who resets their password, and nobody else', function (): void {
    $other = User::factory()->create();
    $client = oauthClientFixture();
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $this->owner, $client)))->assertOk()->json();
    $unusedCode = oauthCode($this, $this->owner, $client);
    $otherTokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $other, $client)))->assertOk()->json();
    $this->post('/logout');

    $this->post('/reset-password', resetForm($this->owner))->assertRedirect('/login')
        ->assertSessionHas('status', 'Your password has been reset and your apps are disconnected. Sign in with your new password.');

    expect(oauthBearerWorks($tokens['access_token']))->toBeFalse()->and(oauthBearerWorks($otherTokens['access_token']))->toBeTrue()
        ->and(Consent::where('user_id', $this->owner->id)->whereNull('revoked_at')->exists())->toBeFalse()
        ->and(Consent::where('user_id', $other->id)->whereNull('revoked_at')->exists())->toBeTrue();
    $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $tokens['refresh_token']])->assertStatus(400);
    $this->postJson('/oauth/token', oauthExchange($client, $unusedCode))->assertStatus(400);
    assertToldAbout($this->owner, AccountChange::PasswordReset);
});

it('ends a reset link when the password is changed, and says so by email', function (): void {
    $form = resetForm($this->owner);
    $this->actingAs($this->owner)->put('/settings/password', ['current_password' => 'password', 'password' => 'New-Password-42!', 'password_confirmation' => 'New-Password-42!'])
        ->assertRedirect('/settings/profile');
    assertToldAbout($this->owner, AccountChange::PasswordChanged);

    $this->post('/logout');
    $this->post('/reset-password', $form)->assertSessionHasErrors('email');
});

it('disconnects apps on a password change only when asked to', function (bool $ticked): void {
    $client = oauthClientFixture();
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $this->owner, $client)))->assertOk()->json();

    $this->actingAs($this->owner)->put('/settings/password', ['current_password' => 'password', 'password' => 'New-Password-42!',
        'password_confirmation' => 'New-Password-42!', 'disconnect_apps' => $ticked])->assertRedirect('/settings/profile')
        ->assertSessionHas('status', $ticked
            ? 'Your password has been changed. Other sessions have been signed out and your apps disconnected.'
            : 'Your password has been changed. Other sessions have been signed out.');

    expect(oauthBearerWorks($tokens['access_token']))->toBe(! $ticked)
        ->and(Consent::where('user_id', $this->owner->id)->whereNull('revoked_at')->exists())->toBe(! $ticked);
    assertToldAbout($this->owner, $ticked ? AccountChange::PasswordChangedAppsDisconnected : AccountChange::PasswordChanged);
})->with(['ticked' => true, 'not ticked' => false]);

it('ends reset links and other sessions when the email address changes, and tells the old address', function (): void {
    $oldEmail = $this->owner->email;
    Password::broker()->createToken($this->owner);
    $otherSession = otherSession($this->owner);
    $remember = $this->owner->remember_token;
    $this->owner->forceFill(['pending_email' => 'new@example.test', 'pending_email_requested_at' => now()])->save();

    $this->actingAs($this->owner)->get(URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['user' => $this->owner->id, 'hash' => sha1('new@example.test')]))->assertRedirect('/settings/profile');

    expect($this->owner->fresh()->email)->toBe('new@example.test')->and($this->owner->fresh()->remember_token)->not->toBe($remember)
        ->and(DB::table('password_reset_tokens')->where('email', $oldEmail)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $otherSession)->exists())->toBeFalse();
    Notification::assertSentOnDemand(AccountSecurityChanged::class, fn (AccountSecurityChanged $notice, array $channels, AnonymousNotifiable $address): bool => $notice->change === AccountChange::EmailChanged
        && $address->routes['mail'] === $oldEmail);
});

it('tells the person about every change to two-factor authentication, but not about a cancelled setup', function (): void {
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->post('/security/2fa');
    $this->delete('/security/2fa');
    Notification::assertNothingSent();

    $this->post('/security/2fa');
    $this->post('/security/2fa/confirm', ['code' => currentCode($this->owner)])->assertRedirect('/security/2fa');
    assertToldAbout($this->owner, AccountChange::TwoFactorEnabled);
    $this->post('/security/2fa/recovery-codes');
    assertToldAbout($this->owner, AccountChange::RecoveryCodesReplaced);
    $this->delete('/security/2fa');
    assertToldAbout($this->owner, AccountChange::TwoFactorDisabled);
});

it('tells the person when a recovery code was used to sign in', function (): void {
    turnOnTwoFactor($this->owner);
    $this->post('/login', ['email' => $this->owner->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => $this->owner->recoveryCodes()[0]])->assertRedirect('/overview');

    assertToldAbout($this->owner, AccountChange::RecoveryCodeUsed);
});

it('writes each account notice without secrets or addresses of other places', function (AccountChange $change): void {
    config(['app.contact_email' => 'help@aether.example']);
    $mail = (new AccountSecurityChanged($change, '1 January 2027 at 10:00 UTC'))->toMail($this->owner);
    $text = (string) $mail->render();

    expect($mail->subject)->not->toBeEmpty()->and($text)->toContain('1 January 2027 at 10:00 UTC')
        ->and(str_contains($text, 'help@aether.example'))->toBe($change === AccountChange::EmailChanged || $change->byAdministrator());
})->with(AccountChange::cases());

it('signs out other sessions when two-factor authentication is turned on', function (): void {
    $otherSession = otherSession($this->owner);
    $strangersSession = otherSession(User::factory()->create());
    $remember = $this->owner->remember_token;
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])->post('/security/2fa');
    $this->post('/security/2fa/confirm', ['code' => currentCode($this->owner)])->assertRedirect('/security/2fa');

    expect(DB::table('sessions')->where('id', $otherSession)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $strangersSession)->exists())->toBeTrue()
        ->and($this->owner->fresh()->remember_token)->not->toBe($remember);
});

it('tells the owner of an app about a new client secret', function (): void {
    $client = oauthClientFixture($this->owner, true);
    $client->forceFill(['name' => "Notes [free](https://evil.example)\n\n# Hi"])->save();
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post("/developer/apps/{$client->id}/secret", ['confirm' => true])->assertRedirect("/developer/apps/{$client->id}");

    Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, function (ApplicationSecurityChanged $notice) use ($client): bool {
        $text = (string) $notice->toMail($this->owner)->render();

        return $notice->change === ApplicationChange::SecretReplaced && $notice instanceof ShouldBeEncrypted && $notice->afterCommit
            && ! str_contains($text, 'href="https://evil.example"') && ! str_contains($text, '<h1># Hi') && str_contains($text, "/developer/apps/{$client->id}");
    });
});

describe('return addresses', function (): void {
    beforeEach(function (): void {
        $this->client = oauthClientFixture($this->owner, true);
        $this->address = "/developer/apps/{$this->client->id}";
        $this->form = ['name' => 'Renamed', 'redirect_urls' => implode("\n", $this->client->redirect_uris), 'scopes' => ['openid']];
        $this->changedForm = [...$this->form, 'redirect_urls' => 'https://other.example/callback'];
        $this->actingAs($this->owner);
    });

    it('changes other settings without asking for the password', function (): void {
        $this->put($this->address, $this->form)->assertRedirect($this->address);

        expect($this->client->fresh()->name)->toBe('Renamed');
        Notification::assertNothingSent();
    });

    it('refuses to change them without the password and keeps everything as it was', function (?string $password): void {
        $this->put($this->address, [...$this->changedForm, ...($password === null ? [] : ['current_password' => $password])])
            ->assertRedirect($this->address.'/edit')->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');

        expect($this->client->fresh()->redirect_uris)->toBe($this->client->redirect_uris)->and($this->client->fresh()->name)->toBe($this->client->name);
        Notification::assertNothingSent();
    })->with(['missing' => null, 'empty' => '', 'wrong' => 'wrong']);

    it('changes them with the password and emails the owner', function (): void {
        $this->put($this->address, [...$this->changedForm, 'current_password' => 'password'])->assertRedirect($this->address);

        expect($this->client->fresh()->redirect_uris)->toBe(['https://other.example/callback']);
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === ApplicationChange::ReturnAddressesChanged);
    });

    it('does not ask again within half an hour of confirming the password', function (): void {
        $this->get($this->address.'/edit')->assertInertia(fn (Assert $page) => $page->where('passwordConfirmed', false));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get($this->address.'/edit')->assertInertia(fn (Assert $page) => $page->where('passwordConfirmed', true));
        $this->travel(1801)->seconds();
        $this->put($this->address, $this->changedForm)->assertSessionHasErrors('current_password');
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->put($this->address, $this->changedForm)->assertRedirect($this->address);
    });
});

describe('administration', function (): void {
    beforeEach(function (): void {
        $this->admin = turnOnTwoFactor(User::factory()->create(['is_admin' => true]));
        // Signed in, for example by "Keep me signed in", without a code in this session.
        $this->actingAs($this->admin)->withSession([TwoFactorProof::SESSION_KEY => null]);
    });

    it('asks for a code first, then opens the page that was asked for', function (): void {
        foreach (['/admin/users', '/admin/audit', '/admin/apps'] as $path) {
            $this->get($path)->assertRedirect('/confirm-two-factor');
        }
        $this->get('/confirm-two-factor')->assertOk()->assertInertia(fn (Assert $page) => $page->component('auth/ConfirmTwoFactor'));
        $this->post('/confirm-two-factor', ['code' => 'invalid'])->assertRedirect('/confirm-two-factor')->assertSessionHasErrors('code');
        $this->get('/admin/apps')->assertRedirect('/confirm-two-factor');

        $this->post('/confirm-two-factor', ['code' => currentCode($this->admin)])->assertRedirect('/admin/apps');
        $this->get('/admin/apps')->assertOk();
        $this->get('/confirm-two-factor')->assertRedirect('/admin/users');
        expect(AuditLog::where('event', OAuthAuditEvent::TwoFactorFailed)->sole()->user_id)->toBe($this->admin->id);
    });

    it('accepts a recovery code once', function (): void {
        $code = $this->admin->recoveryCodes()[0];
        $this->post('/confirm-two-factor', ['recovery_code' => $code])->assertRedirect('/admin/users');
        assertToldAbout($this->admin, AccountChange::RecoveryCodeUsed);

        $this->withSession([TwoFactorProof::SESSION_KEY => null])->post('/confirm-two-factor', ['recovery_code' => $code])->assertSessionHasErrors('recovery_code');
        $this->get('/admin/users')->assertRedirect('/confirm-two-factor');
    });

    it('does not accept a code twice, an empty form or the proof of someone else', function (): void {
        $code = currentCode($this->admin);
        $this->post('/confirm-two-factor')->assertSessionHasErrors('code');
        $this->post('/confirm-two-factor', ['code' => $code])->assertRedirect('/admin/users');
        $this->withSession([TwoFactorProof::SESSION_KEY => null])->post('/confirm-two-factor', ['code' => $code])->assertSessionHasErrors('code');
        $this->withSession([TwoFactorProof::SESSION_KEY => $this->owner->id])->get('/admin/users')->assertRedirect('/confirm-two-factor');
    });

    it('limits wrong codes', function (): void {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/confirm-two-factor', ['code' => 'invalid'])->assertSessionHasErrors('code');
        }
        $this->post('/confirm-two-factor', ['code' => currentCode($this->admin)])->assertTooManyRequests();
    });

    it('does not ask right after a sign-in with a code, or after setting up two-factor authentication', function (): void {
        $this->post('/logout');
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->post('/two-factor-challenge', ['code' => currentCode($this->admin)])->assertRedirect();
        $this->get('/admin/users')->assertOk();

        // As after the server command for a lost phone.
        $this->admin->fresh()->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        auth()->user()->refresh();
        $this->get('/admin/users')->assertRedirect('/setup/two-factor');
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp, TwoFactorProof::SESSION_KEY => null])->post('/security/2fa');
        $this->post('/security/2fa/confirm', ['code' => currentCode($this->admin)]);
        $this->get('/admin/users')->assertOk();
    });

    it('has nothing to ask of someone without two-factor authentication', function (): void {
        $this->actingAs($this->owner)->get('/confirm-two-factor')->assertRedirect('/security/2fa');
        $this->post('/confirm-two-factor', ['code' => '123456'])->assertRedirect('/security/2fa');
        $this->get('/admin/users')->assertForbidden();
    });
});

describe('an unfinished two-factor sign-in', function (): void {
    beforeEach(function (): void {
        turnOnTwoFactor($this->owner);
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    });

    it('expires after ten minutes', function (): void {
        $this->travel(599)->seconds();
        $this->get('/two-factor-challenge')->assertOk();
        $this->travel(2)->seconds();
        $this->post('/two-factor-challenge', ['recovery_code' => $this->owner->recoveryCodes()[0]])->assertRedirect('/login')
            ->assertSessionHas('status', 'This sign-in is no longer valid. Enter your password again.');
        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertRedirect('/login');
    });

    it('ends when the password changes', function (): void {
        $challenge = session('login');
        $this->flushSession();
        $this->post('/reset-password', resetForm($this->owner))->assertRedirect('/login');

        $this->withSession(['login' => $challenge])->get('/two-factor-challenge')->assertRedirect('/login');
        $this->withSession(['login' => $challenge])->post('/two-factor-challenge', ['recovery_code' => $this->owner->recoveryCodes()[0]])->assertRedirect('/login');
        $this->assertGuest();
    });
});
