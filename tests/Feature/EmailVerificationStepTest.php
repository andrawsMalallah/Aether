<?php

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Notifications\EmailChangeRequested;
use App\Notifications\VerifyAccountEmail;
use App\Notifications\VerifyChangedEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

/** The links sent to a new address so far, oldest first. */
function linksTo(string $email): array
{
    return Notification::sent(new AnonymousNotifiable, VerifyChangedEmail::class, fn (VerifyChangedEmail $notice, array $channels, object $to): bool => $to->routes['mail'] === $email)
        ->map(fn (VerifyChangedEmail $notice): string => $notice->toMail(new AnonymousNotifiable)->actionUrl)->values()->all();
}

function confirmLink(User $user, string $email): string
{
    return URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['user' => $user->id, 'hash' => sha1($email)]);
}

it('shows the address that waits and whether the change can be cancelled', function (Closure $account, string $address, bool $canCancel): void {
    $this->actingAs($account()->fresh())->get('/email/verify')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/VerifyEmail')->where('address', $address)->where('canCancel', $canCancel));
})->with([
    'never verified' => [fn () => User::factory()->unverified()->create(['email' => 'first@example.test']), 'first@example.test', false],
    'verified, with a change waiting' => [fn () => User::factory()->pendingEmail('new@example.test')->create(), 'new@example.test', true],
    'the seeded administrator' => [fn () => User::factory()->unverified()->pendingEmail('owner@example.test')->create(['is_admin' => true, 'must_change_email' => true]), 'owner@example.test', true],
]);

it('still opens the link after too many corrections and resends', function (): void {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user);
    foreach (range(1, 6) as $attempt) {
        $this->put('/email/verify/address', ['email' => 'right@example.test', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
    }
    $this->post('/email/verification-notification')->assertTooManyRequests();
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('does not promise that the account stays open while a new address waits', function (): void {
    $text = (string) (new VerifyChangedEmail(1, 'new@example.test', now()->addHour()->toImmutable()))->toMail(new AnonymousNotifiable)->render();
    expect($text)->not->toContain('stays active');
});

it('sends a finished person on', function (): void {
    $this->actingAs(User::factory()->create())->get('/email/verify')->assertRedirect('/overview');
});

it('locks the account from settings until the new address is verified', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->put('/settings/email', ['email' => 'new@example.test', 'current_password' => 'password'])->assertRedirect('/email/verify')->assertSessionHas('status');
    $this->get('/overview')->assertRedirect('/email/verify');
});

describe('sending again', function (): void {
    it('repeats the link of an address that was never verified', function (): void {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->from('/email/verify')->post('/email/verification-notification')->assertRedirect('/email/verify')->assertSessionHas('status');
        Notification::assertSentToTimes($user, VerifyAccountEmail::class, 1);
    });

    it('gives a waiting change another hour', function (): void {
        $user = User::factory()->pendingEmail('new@example.test')->create();
        $this->travel(2)->hours();
        $this->actingAs($user)->get(confirmLink($user, 'new@example.test'))->assertForbidden();
        $this->post('/email/verification-notification')->assertRedirect('/email/verify');
        $this->get(linksTo('new@example.test')[0])->assertRedirect('/settings/profile');
        expect($user->fresh()->email)->toBe('new@example.test');
    });

    it('sends nothing to an address another account uses, with the same answer', function (): void {
        User::factory()->create(['email' => 'taken@example.test']);
        $this->actingAs(User::factory()->pendingEmail('taken@example.test')->create())->post('/email/verification-notification')
            ->assertRedirect('/email/verify')->assertSessionHasNoErrors()->assertSessionHas('status');
        Notification::assertNothingSent();
    });

    it('sends nothing for an account that waits for no address', function (): void {
        $this->actingAs(User::factory()->create())->post('/email/verification-notification')->assertRedirect('/overview');
        Notification::assertNothingSent();
    });

    it('limits how often', function (): void {
        $this->actingAs(User::factory()->unverified()->create());
        foreach (range(1, 6) as $attempt) {
            $this->post('/email/verification-notification')->assertRedirect();
        }
        $this->post('/email/verification-notification')->assertTooManyRequests();
        $this->put('/email/verify/address', ['email' => 'other@example.test', 'current_password' => 'password'])->assertTooManyRequests();
    });
});

describe('correcting the address', function (): void {
    it('sends a new link and ends the earlier one', function (): void {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/settings/email', ['email' => 'mistyped@example.test', 'current_password' => 'password']);
        $this->put('/email/verify/address', ['email' => ' Correct@Example.test ', 'current_password' => 'password'])->assertRedirect('/email/verify')->assertSessionHasNoErrors();

        $this->get(linksTo('mistyped@example.test')[0])->assertForbidden();
        $this->get(linksTo('correct@example.test')[0])->assertRedirect('/settings/profile');
        expect($user->fresh()->email)->toBe('correct@example.test')->and($user->fresh()->nextSetupStep())->toBeNull();
    });

    it('works for an address that was never verified, and writes nothing to it', function (): void {
        $user = User::factory()->unverified()->create(['email' => 'mistyped@example.test']);
        $this->actingAs($user)->put('/email/verify/address', ['email' => 'correct@example.test', 'current_password' => 'password'])->assertRedirect('/email/verify');
        $this->get(linksTo('correct@example.test')[0])->assertRedirect();

        expect($user->fresh()->email)->toBe('correct@example.test')->and($user->fresh()->hasVerifiedEmail())->toBeTrue();
        Notification::assertNotSentTo($user, EmailChangeRequested::class);
        Notification::assertSentOnDemandTimes(AccountSecurityChanged::class, 0);
    });

    it('needs the password and another address', function (array $change, string $field): void {
        $user = User::factory()->unverified()->create(['email' => 'mistyped@example.test']);
        $this->actingAs($user)->put('/email/verify/address', ['email' => 'correct@example.test', 'current_password' => 'password', ...$change])
            ->assertRedirect('/email/verify')->assertSessionHasErrors($field);
        expect($user->fresh()->pending_email)->toBeNull();
        Notification::assertNothingSent();
    })->with([[['current_password' => 'wrong'], 'current_password'], [['email' => 'Mistyped@example.test'], 'email'], [['email' => 'no address'], 'email']]);

    it('is for an account that waits for an address, and no other', function (): void {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/email/verify/address', ['email' => 'new@example.test', 'current_password' => 'password'])->assertForbidden();
        $this->delete('/email/verify/address')->assertForbidden();
        $this->actingAs(User::factory()->needsFirstSignIn()->create()->fresh())->delete('/email/verify/address')->assertRedirect('/setup/account');
    });
});

describe('cancelling', function (): void {
    it('opens the account again with its old address', function (): void {
        $user = User::factory()->pendingEmail('new@example.test')->create();
        $link = confirmLink($user, 'new@example.test');
        $this->actingAs($user)->delete('/email/verify/address')->assertRedirect('/settings/profile')->assertSessionHas('status');

        expect($user->fresh()->pending_email)->toBeNull()->and(AuditLog::sole()->event)->toBe(OAuthAuditEvent::EmailChangeCancelled);
        $this->get('/overview')->assertOk();
        $this->get($link)->assertForbidden();
    });

    it('takes the seeded administrator back to entering an address', function (): void {
        $admin = User::factory()->unverified()->pendingEmail('mistyped@example.test')->create(['is_admin' => true, 'must_change_email' => true]);
        $this->actingAs($admin)->delete('/email/verify/address')->assertRedirect('/setup/account');
        $this->get('/setup/account')->assertOk();
    });

    it('cannot skip an address that was never verified', function (): void {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->delete('/email/verify/address')->assertForbidden();
        expect($user->fresh()->nextSetupStep())->not->toBeNull();
    });
});

describe('confirming', function (): void {
    it('unlocks, signs out other sessions and tells the old address only when it was verified', function (bool $verified): void {
        $user = User::factory()->pendingEmail('new@example.test')->create(['email' => 'old@example.test', 'email_verified_at' => $verified ? now() : null, 'must_change_email' => ! $verified]);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->actingAs($user)->get(confirmLink($user, 'new@example.test'))->assertRedirect($verified ? '/settings/profile' : '/overview');

        $user = $user->fresh();
        expect([$user->email, $user->hasVerifiedEmail(), $user->must_change_email, $user->nextSetupStep()])->toBe(['new@example.test', true, false, null]);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        Notification::assertSentOnDemandTimes(AccountSecurityChanged::class, $verified ? 1 : 0);
        if ($verified) {
            Notification::assertSentOnDemand(AccountSecurityChanged::class, fn (AccountSecurityChanged $notice, array $channels, object $to): bool => $notice->change === AccountChange::EmailChanged && $to->routes['mail'] === 'old@example.test');
        }
    })->with([true, false]);

    it('continues to the page the person first wanted', function (): void {
        $user = User::factory()->pendingEmail('new@example.test')->create();
        $this->actingAs($user)->get('/security/sessions')->assertRedirect('/email/verify');
        $this->get(confirmLink($user, 'new@example.test'))->assertRedirect('/security/sessions');
    });

    it('leads an administrator on to two-factor', function (): void {
        $admin = User::factory()->unverified()->pendingEmail('owner@example.test')->create(['is_admin' => true, 'must_change_email' => true]);
        $this->actingAs($admin)->get('/admin/users')->assertRedirect('/email/verify');
        $this->get(confirmLink($admin, 'owner@example.test'))->assertRedirect('/overview');
        $this->actingAs($admin->fresh())->get('/overview')->assertRedirect('/setup/two-factor');
    });
});

describe('where a new account starts', function (): void {
    beforeEach(function (): void {
        $this->user = User::factory()->unverified()->create(['email' => 'first@example.test']);
        $this->firstLink = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $this->user->id, 'hash' => sha1('first@example.test')]);
        // They looked around before they opened the link.
        $this->actingAs($this->user)->get('/settings/profile')->assertRedirect('/email/verify');
    });

    it('is Overview after the first link', function (): void {
        $this->get($this->firstLink)->assertRedirect('/overview')->assertSessionMissing('url.intended');
        $this->get('/overview')->assertOk();
    });

    it('is Overview after a corrected address too', function (): void {
        $this->put('/email/verify/address', ['email' => 'correct@example.test', 'current_password' => 'password']);
        $this->get(linksTo('correct@example.test')[0])->assertRedirect('/overview')->assertSessionHas('status');
    });

    it('is Overview when the link was opened in another browser', function (): void {
        auth()->user()->markEmailAsVerified();
        $this->get('/email/verify')->assertRedirect('/overview');
    });

    it('is the app that waits for them', function (string $link): void {
        $this->get(oauthAuthorizeUrl(oauthParameters(oauthClientFixture())))->assertRedirect('/email/verify');
        $this->put('/email/verify/address', ['email' => 'correct@example.test', 'current_password' => 'password']);
        $this->get($link === 'first' ? $this->firstLink : linksTo('correct@example.test')[0])->assertRedirectContains('/oauth/authorize');
    })->with(['first', 'corrected']);
});
