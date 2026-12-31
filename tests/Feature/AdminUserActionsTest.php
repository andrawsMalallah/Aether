<?php

use App\Actions\Admin\ChangeAdministrator;
use App\Actions\Maintenance\EraseDeletedAccounts;
use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Enums\OAuthClientStatus;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Notifications\AdministratorsChanged;
use App\Notifications\ResetAccountPassword;
use App\Services\Authentication\TwoFactorChallenge;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const SUSPENDED_MESSAGE = 'Your account is suspended. Contact the Aether operator at help@aether.example.';

beforeEach(function (): void {
    config(['session.driver' => 'database', 'session.connection' => null, 'app.contact_email' => 'help@aether.example']);
    Notification::fake();
    $this->admin = administratorFixture();
    $this->person = User::factory()->create(['is_developer' => true]);
});

function asAdministrator(object $test): object
{
    return $test->actingAs($test->admin)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
}

/** Two sessions of the person, so an action has something to end. */
function sessionsOf(User $user): int
{
    return DB::table('sessions')->where('user_id', $user->id)->count();
}

function openSessionsFor(User $user): void
{
    foreach (['phone', 'laptop'] as $device) {
        DB::table('sessions')->insert(['id' => $device.'-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    }
}

describe('who may act', function (): void {
    it('refuses guests, other people and administrators without a recent password', function (string $action): void {
        $address = "/admin/users/{$this->person->id}/{$action}";
        $this->post($address, ['confirm' => true])->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->post($address, ['confirm' => true])->assertForbidden();
        $this->actingAs($this->admin)->post($address, ['confirm' => true])->assertRedirect('/confirm-password');
        asAdministrator($this)->post($address)->assertSessionHasErrors('confirm');

        expect(AuditLog::whereNotNull('target_user_id')->count())->toBe(0);
        Notification::assertNothingSent();
    })->with(['suspend', 'restore', 'sign-out', 'require-password-reset', 'add-administrator', 'remove-administrator']);

    it('refuses actions on yourself and on another administrator', function (string $action): void {
        $other = administratorFixture();
        foreach ([$this->admin, $other] as $target) {
            asAdministrator($this)->post("/admin/users/{$target->id}/{$action}", ['confirm' => true])->assertForbidden();
        }
    })->with(['suspend', 'sign-out', 'require-password-reset', 'add-administrator']);

    it('tells the pages which actions are possible', function (): void {
        asAdministrator($this)->get('/admin/users')->assertInertia(fn (Assert $page) => $page
            ->where('users.data.0.canSuspend', false)->where('users.data.1.canSuspend', true)->where('users.data.1.canRestore', false));
        $this->get('/admin/users/'.$this->person->id)->assertInertia(fn (Assert $page) => $page->where('can', [
            'suspend' => true, 'restore' => false, 'signOut' => true, 'requirePasswordReset' => true, 'addAdministrator' => false, 'removeAdministrator' => false,
        ]));
        $this->person->forceFill(['suspended_at' => now()])->save();
        $this->get('/admin/users/'.$this->person->id)->assertInertia(fn (Assert $page) => $page->where('user.suspended', true)->where('can', [
            'suspend' => false, 'restore' => true, 'signOut' => false, 'requirePasswordReset' => false, 'addAdministrator' => false, 'removeAdministrator' => false,
        ]));
        $this->get('/admin/users?verification=suspended')->assertInertia(fn (Assert $page) => $page->where('users.total', 1)->where('users.data.0.id', $this->person->id));
    });
});

describe('suspending', function (): void {
    it('ends every access of the person and of the apps they own', function (): void {
        $user = User::factory()->create();
        $otherApp = oauthClientFixture();
        $ownApp = oauthClientFixture($this->person);
        $own = $this->postJson('/oauth/token', oauthExchange($otherApp, oauthCode($this, $this->person, $otherApp)))->assertOk()->json();
        $throughApp = $this->postJson('/oauth/token', oauthExchange($ownApp, oauthCode($this, $user, $ownApp)))->assertOk()->json();
        $unusedCode = oauthCode($this, $user, $ownApp);
        openSessionsFor($this->person);
        $remember = $this->person->fresh()->remember_token;

        asAdministrator($this)->post("/admin/users/{$this->person->id}/suspend", ['confirm' => true])->assertRedirect()->assertSessionHas('status');

        expect($this->person->fresh()->suspended_at)->not->toBeNull()->and($this->person->fresh()->remember_token)->not->toBe($remember)
            ->and(sessionsOf($this->person))->toBe(0)
            ->and(oauthBearerWorks($own['access_token']))->toBeFalse()->and(oauthBearerWorks($throughApp['access_token']))->toBeFalse()
            ->and($ownApp->fresh()->status)->toBe(OAuthClientStatus::Live);
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $ownApp->id, 'refresh_token' => $throughApp['refresh_token']])->assertUnauthorized();
        $this->postJson('/oauth/token', oauthExchange($ownApp, $unusedCode))->assertUnauthorized();
        $this->actingAs($user)->get(oauthAuthorizeUrl(oauthParameters($ownApp)))->assertUnauthorized();
        Notification::assertSentTo($this->person, AccountSecurityChanged::class, fn (AccountSecurityChanged $notice): bool => $notice->change === AccountChange::AccountSuspended);
        $log = AuditLog::where('event', OAuthAuditEvent::UserSuspended)->sole();
        expect([$log->user_id, $log->target_user_id])->toBe([$this->admin->id, $this->person->id]);
    });

    it('stops a machine app of the person from getting or using a token', function (): void {
        $service = oauthClientFixture($this->person, true);
        $service->forceFill(['app_type' => 'm2m', 'grant_types' => ['client_credentials'], 'allowed_scopes' => ['stats:read']])->save();
        $request = ['grant_type' => 'client_credentials', 'client_id' => $service->id, 'client_secret' => $service->plainSecret, 'scope' => 'stats:read'];
        $this->postJson('/oauth/token', $request)->assertOk();
        $this->person->forceFill(['suspended_at' => now()])->save();
        $this->postJson('/oauth/token', $request)->assertUnauthorized();
        $this->person->forceFill(['suspended_at' => null])->save();
        $this->postJson('/oauth/token', $request)->assertOk();
    });

    it('tells the person only after the right password', function (bool $twoFactor): void {
        if ($twoFactor) {
            $this->person->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();
        }
        $this->person->forceFill(['suspended_at' => now()])->save();
        $wrong = $this->post('/login', ['email' => $this->person->email, 'password' => 'wrong'])->assertRedirect();
        $wrong->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->post('/login', ['email' => $this->person->email, 'password' => 'password'])->assertSessionHasErrors(['email' => SUSPENDED_MESSAGE]);
        $this->assertGuest();
        expect(session()->has('login.id'))->toBeFalse()->and(AuditLog::where('event', OAuthAuditEvent::LoginSucceeded)->exists())->toBeFalse()
            ->and(AuditLog::where('event', OAuthAuditEvent::LoginFailed)->orderBy('id')->pluck('details')->all())->toBe([null, ['reason' => 'account suspended']]);
        Notification::assertNothingSent();
    })->with([false, true]);

    it('ends a sign-in that waits for its code, and an open page', function (): void {
        $this->person->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode(['spare-code'])), 'two_factor_confirmed_at' => now()])->save();
        $this->withSession(['login.id' => $this->person->id]);
        TwoFactorChallenge::begin(session()->driver(), $this->person);
        $this->person->forceFill(['suspended_at' => now()])->save();
        $this->post('/two-factor-challenge', ['recovery_code' => 'spare-code'])->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($this->person)->get('/overview')->assertRedirect('/login')->assertSessionHas('status', SUSPENDED_MESSAGE);
        $this->assertGuest();
    });

    it('sends no reset link and accepts no earlier one', function (): void {
        $token = Password::broker()->createToken($this->person);
        $this->person->forceFill(['suspended_at' => now()])->save();
        $this->post('/forgot-password', ['email' => $this->person->email])->assertSessionHas('status', 'If an account matches this address, a password reset link will arrive shortly.');
        Notification::assertNothingSent();
        $this->post('/reset-password', ['email' => $this->person->email, 'token' => $token, 'password' => 'Reset-Password-42!', 'password_confirmation' => 'Reset-Password-42!'])->assertForbidden();
    });

    it('restores the person and their apps, without the old access', function (): void {
        $user = User::factory()->create();
        $app = oauthClientFixture($this->person);
        $tokens = $this->postJson('/oauth/token', oauthExchange($app, oauthCode($this, $user, $app)))->assertOk()->json();
        asAdministrator($this)->post("/admin/users/{$this->person->id}/suspend", ['confirm' => true]);
        $this->post("/admin/users/{$this->person->id}/suspend", ['confirm' => true])->assertForbidden();
        $this->post("/admin/users/{$this->person->id}/restore", ['confirm' => true])->assertRedirect()->assertSessionHas('status');

        expect($this->person->fresh()->suspended_at)->toBeNull()->and(oauthBearerWorks($tokens['access_token']))->toBeFalse()
            ->and(AuditLog::where('event', OAuthAuditEvent::UserRestored)->sole()->target_user_id)->toBe($this->person->id);
        Notification::assertSentTo($this->person, AccountSecurityChanged::class, fn (AccountSecurityChanged $notice): bool => $notice->change === AccountChange::AccountRestored);
        $this->postJson('/oauth/token', oauthExchange($app, oauthCode($this, $user, $app)))->assertOk();
        $this->post('/logout');
        $this->post('/login', ['email' => $this->person->email, 'password' => 'password'])->assertRedirect('/overview');
        $this->post("/admin/users/{$this->person->id}/restore", ['confirm' => true])->assertForbidden();
    });
});

it('signs a person out everywhere and leaves their apps connected', function (): void {
    $client = oauthClientFixture();
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $this->person, $client)))->assertOk()->json();
    openSessionsFor($this->person);
    openSessionsFor($this->admin);
    asAdministrator($this)->from("/admin/users/{$this->person->id}")->post("/admin/users/{$this->person->id}/sign-out", ['confirm' => true])->assertRedirect("/admin/users/{$this->person->id}")->assertSessionHas('status');

    expect(sessionsOf($this->person))->toBe(0)->and(sessionsOf($this->admin))->toBeGreaterThan(0)->and(oauthBearerWorks($tokens['access_token']))->toBeTrue()
        ->and(AuditLog::where('event', OAuthAuditEvent::UserSignedOut)->sole()->target_user_id)->toBe($this->person->id);
});

it('makes the old password useless and emails a working reset link', function (): void {
    $client = oauthClientFixture();
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $this->person, $client)))->assertOk()->json();
    openSessionsFor($this->person);
    $this->person->forceFill(['pending_email' => 'pending@example.test', 'pending_email_requested_at' => now()])->save();
    asAdministrator($this)->from("/admin/users/{$this->person->id}")->post("/admin/users/{$this->person->id}/require-password-reset", ['confirm' => true])->assertRedirect("/admin/users/{$this->person->id}");

    expect(Hash::check('password', $this->person->fresh()->password))->toBeFalse()->and($this->person->fresh()->pending_email)->toBeNull()
        ->and(sessionsOf($this->person))->toBe(0)->and(oauthBearerWorks($tokens['access_token']))->toBeFalse()
        ->and(Consent::where('user_id', $this->person->id)->whereNull('revoked_at')->exists())->toBeFalse()
        ->and(AuditLog::where('event', OAuthAuditEvent::PasswordResetRequired)->sole()->target_user_id)->toBe($this->person->id);
    $notice = Notification::sent($this->person, ResetAccountPassword::class)->sole();
    expect((string) $notice->toMail($this->person)->render())->toContain('An administrator')->toContain('old password no longer works');
    $this->post('/logout');
    $this->post('/reset-password', ['email' => $this->person->email, 'token' => $notice->token, 'password' => 'Reset-Password-42!', 'password_confirmation' => 'Reset-Password-42!'])->assertRedirect('/login')->assertSessionHasNoErrors();
});

describe('administrators', function (): void {
    beforeEach(function (): void {
        $this->person->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();
    });

    it('adds one, tells everyone concerned, and lets the first be removed by the second', function (): void {
        $third = administratorFixture();
        asAdministrator($this)->post("/admin/users/{$this->person->id}/add-administrator", ['confirm' => true])->assertRedirect("/admin/users/{$this->person->id}");
        expect($this->person->fresh()->is_admin)->toBeTrue()->and(AuditLog::where('event', OAuthAuditEvent::AdministratorAdded)->sole()->target_user_id)->toBe($this->person->id);
        Notification::assertSentTo($this->person, AccountSecurityChanged::class, fn (AccountSecurityChanged $notice): bool => $notice->change === AccountChange::AdministratorAdded);
        Notification::assertSentTo($third, AdministratorsChanged::class, fn (AdministratorsChanged $notice): bool => $notice->added && $notice->name === $this->person->name && $notice->changedBy === $this->admin->name);
        Notification::assertNotSentTo([$this->admin, $this->person], AdministratorsChanged::class);

        $this->actingAs($this->person->fresh())->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post("/admin/users/{$this->admin->id}/remove-administrator", ['confirm' => true])->assertRedirect();
        expect($this->admin->fresh()->is_admin)->toBeFalse()->and(AuditLog::where('event', OAuthAuditEvent::AdministratorRemoved)->sole()->user_id)->toBe($this->person->id);
        $this->actingAs($this->admin->fresh())->get('/admin/users')->assertForbidden();
    });

    it('needs a verified email address and two-factor authentication', function (array $state): void {
        $this->person->forceFill($state)->save();
        asAdministrator($this)->post("/admin/users/{$this->person->id}/add-administrator", ['confirm' => true])->assertForbidden();
        expect($this->person->fresh()->is_admin)->toBeFalse();
    })->with([[['email_verified_at' => null]], [['two_factor_confirmed_at' => null]], [['suspended_at' => '2026-12-31 10:00:00']]]);

    it('never removes yourself, nor acts for someone who has just been removed', function (): void {
        asAdministrator($this)->post("/admin/users/{$this->admin->id}/remove-administrator", ['confirm' => true])->assertForbidden();
        $other = administratorFixture();
        // The other administrator was faster: this request still carries the user as it was loaded.
        DB::table('users')->where('id', $this->admin->id)->update(['is_admin' => false]);
        expect(fn () => app(ChangeAdministrator::class)->handle($other, false))->toThrow(AuthorizationException::class);
        expect($other->fresh()->is_admin)->toBeTrue();
    });

    it('writes the names in the email as plain text', function (): void {
        $text = (string) (new AdministratorsChanged(true, "[free](https://evil.example)\n\n# Hi", '<b>Admin</b>', '1 January 2027 at 10:00 UTC'))->toMail($this->admin)->render();
        expect($text)->not->toContain('href="https://evil.example"')->not->toContain('<b>Admin</b>')->not->toContain('<h1># Hi');
    });
});

describe('a lost phone', function (): void {
    beforeEach(function (): void {
        $this->person->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();
        openSessionsFor($this->person);
    });

    it('turns two-factor off from the server, on the record', function (): void {
        $this->artisan('account:turn-off-two-factor', ['email' => strtoupper($this->person->email)])
            ->expectsConfirmation("Turn off two-factor authentication for {$this->person->email}?", 'yes')->assertSuccessful();

        expect($this->person->fresh()->two_factor_secret)->toBeNull()->and($this->person->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()->and(sessionsOf($this->person))->toBe(0);
        $log = AuditLog::where('event', OAuthAuditEvent::TwoFactorDisabled)->sole();
        expect([$log->user_id, $log->target_user_id, $log->details, $log->ip_address])->toBe([null, $this->person->id, ['by' => 'server command'], null]);
        Notification::assertSentTo($this->person, AccountSecurityChanged::class, fn (AccountSecurityChanged $notice): bool => $notice->change === AccountChange::TwoFactorDisabled);
    });

    it('changes nothing without a yes, for an unknown address or without two-factor', function (): void {
        $this->artisan('account:turn-off-two-factor', ['email' => $this->person->email])
            ->expectsConfirmation("Turn off two-factor authentication for {$this->person->email}?", 'no')->assertFailed();
        $this->artisan('account:turn-off-two-factor', ['email' => 'unknown@example.test'])->assertFailed();
        $this->artisan('account:turn-off-two-factor', ['email' => User::factory()->create()->email])->assertFailed();
        expect($this->person->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue()->and(AuditLog::count())->toBe(0);
    });
});

describe('the audit log', function (): void {
    it('records address, browser and recovery code use', function (): void {
        $this->person->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode(['spare-code'])), 'two_factor_confirmed_at' => now()])->save();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/140.0']);
        $this->post('/login', ['email' => $this->person->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => 'spare-code'])->assertRedirect('/overview');

        $log = AuditLog::where('event', OAuthAuditEvent::RecoveryCodeUsed)->sole();
        expect([$log->user_id, $log->ip_address, $log->browser])->toBe([$this->person->id, '203.0.113.9', 'Chrome on Windows'])
            ->and(AuditLog::get()->toJson())->not->toContain('spare-code');
    });

    it('says what changed in an app', function (): void {
        $client = oauthClientFixture($this->person, true);
        $old = $client->redirect_uris[0];
        $this->actingAs($this->person)->put("/developer/apps/{$client->id}", ['name' => 'Renamed', 'redirect_urls' => 'https://other.example/callback', 'scopes' => $client->allowed_scopes, 'current_password' => 'password'])->assertSessionHasNoErrors();

        expect(AuditLog::where('event', OAuthAuditEvent::ClientUpdated)->sole()->details)
            ->toBe(['changed' => ['name', 'return addresses'], 'added' => ['https://other.example/callback'], 'removed' => [$old]]);
    });

    it('shows both people and finds an entry by either', function (): void {
        asAdministrator($this)->post("/admin/users/{$this->person->id}/sign-out", ['confirm' => true]);
        foreach ([$this->person->id, $this->person->email, $this->admin->email] as $actor) {
            $this->get('/admin/audit?'.http_build_query(['actor' => $actor, 'event' => 'user.signed_out']))->assertInertia(fn (Assert $page) => $page->where('logs.total', 1)
                ->where('logs.data.0.actor_name', $this->admin->name)->where('logs.data.0.target_name', $this->person->name)->where('logs.data.0.ip_address', '127.0.0.1')->has('logs.data.0.browser'));
        }
    });

    it('forgets the address and browser of an erased account', function (): void {
        AuditLog::create(['user_id' => $this->person->id, 'event' => OAuthAuditEvent::LoginSucceeded])->forceFill(['ip_address' => '203.0.113.9', 'browser' => 'Chrome on Windows'])->save();
        AuditLog::create(['user_id' => $this->admin->id, 'event' => OAuthAuditEvent::LoginSucceeded])->forceFill(['ip_address' => '203.0.113.7', 'browser' => 'Edge on Windows'])->save();
        $this->person->forceFill(['deletion_requested_at' => now()->subDays(31), 'deletion_due_at' => now()->subDay()])->save();
        app(EraseDeletedAccounts::class)->handle();

        expect(AuditLog::where('user_id', $this->person->id)->whereNotNull('ip_address')->orWhere('user_id', $this->person->id)->whereNotNull('browser')->exists())->toBeFalse()
            ->and(AuditLog::where('user_id', $this->admin->id)->sole()->ip_address)->toBe('203.0.113.7');
    });
});
