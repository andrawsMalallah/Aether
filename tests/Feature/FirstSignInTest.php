<?php

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\VerifyAccountEmail;
use App\Notifications\VerifyChangedEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

const OWN_PASSWORD = ['current_password' => 'password', 'password' => 'Own-Password-42!', 'password_confirmation' => 'Own-Password-42!'];

function seededAdministrator(): User
{
    return User::factory()->needsFirstSignIn()->create(['email' => 'dummy@example.test', 'is_admin' => true, 'must_change_email' => true])->fresh();
}

it('asks each account only for what it has to change', function (Closure $account, bool $password, bool $email): void {
    $this->actingAs($account())->get('/setup/account')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('setup/Account')->where('asksPassword', $password)->where('asksEmail', $email));
})->with([
    'the seeded administrator' => [fn () => seededAdministrator(), true, true],
    'an account made in administration' => [fn () => User::factory()->needsFirstSignIn()->create()->fresh(), true, false],
    'after a cancelled address' => [fn () => tap(seededAdministrator())->forceFill(['must_change_password' => false]), false, true],
]);

it('gives the seeded administrator their own address and password', function (): void {
    $admin = seededAdministrator();
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($admin)->post('/setup/account', [...OWN_PASSWORD, 'email' => ' Owner@Example.TEST '])->assertRedirect('/email/verify')->assertSessionHasNoErrors();

    $admin = $admin->fresh();
    expect(Hash::check('Own-Password-42!', $admin->password))->toBeTrue()->and($admin->must_change_password)->toBeFalse()
        ->and($admin->email)->toBe('dummy@example.test')->and($admin->pending_email)->toBe('owner@example.test')->and($admin->hasVerifiedEmail())->toBeFalse()
        ->and(AuditLog::orderBy('id')->pluck('event')->all())->toBe([OAuthAuditEvent::PasswordChanged, OAuthAuditEvent::EmailChangeRequested]);
    $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
    Notification::assertSentOnDemand(VerifyChangedEmail::class, fn (VerifyChangedEmail $notice, array $channels, object $to): bool => $to->routes['mail'] === 'owner@example.test');
    Notification::assertNothingSentTo($admin);
});

it('lets a new person choose a password, and only then sends the verification link', function (): void {
    $user = User::factory()->needsFirstSignIn()->create()->fresh();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/overview');
    Notification::assertNothingSent();

    $this->post('/setup/account', OWN_PASSWORD)->assertRedirect('/email/verify')->assertSessionHasNoErrors();
    expect($user->fresh()->must_change_password)->toBeFalse()->and($user->fresh()->pending_email)->toBeNull();
    Notification::assertSentToTimes($user, VerifyAccountEmail::class, 1);
    Notification::assertCount(1);
});

it('asks only for an address when the password is already their own', function (): void {
    $admin = tap(seededAdministrator()->forceFill(['must_change_password' => false]))->save();
    $this->actingAs($admin)->post('/setup/account', ['current_password' => 'password', 'email' => 'owner@example.test', 'password' => 'Not-Asked-For-42!'])->assertRedirect('/email/verify');
    expect($admin->fresh()->pending_email)->toBe('owner@example.test')->and(Hash::check('password', $admin->fresh()->password))->toBeTrue();
});

it('refuses what would leave the account as it was', function (array $change, string $field): void {
    $admin = seededAdministrator();
    $this->actingAs($admin)->post('/setup/account', [...OWN_PASSWORD, 'email' => 'owner@example.test', ...$change])->assertRedirect('/setup/account')->assertSessionHasErrors($field);
    expect($admin->fresh()->must_change_password)->toBeTrue()->and($admin->fresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
})->with([
    'a wrong current password' => [['current_password' => 'wrong'], 'current_password'],
    'the temporary password again' => [['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'], 'password'],
    'two different passwords' => [['password_confirmation' => 'Another-Password-42!'], 'password'],
    'no password' => [['password' => ''], 'password'],
    'the temporary address again' => [['email' => 'Dummy@example.test'], 'email'],
    'no address' => [['email' => ''], 'email'],
]);

it('says the temporary password cannot stay, even when it is a strong one', function (): void {
    $user = User::factory()->needsFirstSignIn()->create(['password' => 'Strong-Temporary-42!'])->fresh();
    $this->actingAs($user)->post('/setup/account', ['current_password' => 'Strong-Temporary-42!', 'password' => 'Strong-Temporary-42!', 'password_confirmation' => 'Strong-Temporary-42!'])
        ->assertSessionHasErrors(['password' => 'Choose a password that differs from the temporary one.']);
});

it('sends no link to an address that another account uses, with the same answer', function (): void {
    User::factory()->create(['email' => 'taken@example.test']);
    $this->actingAs(seededAdministrator())->post('/setup/account', [...OWN_PASSWORD, 'email' => 'taken@example.test'])->assertRedirect('/email/verify')->assertSessionHasNoErrors();
    Notification::assertNothingSent();
});

it('is closed to guests and to accounts with nothing to change', function (): void {
    $this->get('/setup/account')->assertRedirect('/login');
    $this->post('/setup/account', OWN_PASSWORD)->assertRedirect('/login');
    $user = User::factory()->create();
    $this->actingAs($user)->get('/setup/account')->assertRedirect('/overview');
    $this->post('/setup/account', OWN_PASSWORD)->assertForbidden();
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});
