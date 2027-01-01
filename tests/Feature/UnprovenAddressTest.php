<?php

use App\Models\User;
use App\Notifications\AccountDeletionRequested;
use App\Notifications\NewBrowserSignIn;
use App\Notifications\ResetAccountPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

const RESET_ANSWER = 'If an account matches this address, a password reset link will arrive shortly.';

/** Whoever owns a mistyped address must not get a way into these. */
dataset('accounts without a reset link', [
    'a temporary password' => [fn () => User::factory()->needsFirstSignIn()->create()],
    'an administrator with a temporary address' => [fn () => User::factory()->unverified()->create(['is_admin' => true, 'must_change_email' => true])],
    'an address its person has already corrected' => [fn () => User::factory()->unverified()->pendingEmail('right@example.test')->create()],
    'an administrator who never verified' => [fn () => User::factory()->unverified()->create(['is_admin' => true])],
]);

it('writes about a sign-in only to an address that is verified', function (): void {
    $unverified = User::factory()->unverified()->create();
    $verified = User::factory()->create();
    foreach ([$unverified, $verified] as $user) {
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->post('/logout');
    }
    Notification::assertNotSentTo($unverified, NewBrowserSignIn::class);
    Notification::assertSentTo($verified, NewBrowserSignIn::class);
});

it('keeps that rule for an email that has a condition of its own', function (): void {
    $user = User::factory()->unverified()->create(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(30)])->fresh();
    $email = new AccountDeletionRequested($user->deletion_due_at->toISOString());
    expect($email->shouldSend($user, 'mail'))->toBeFalse();
    $user->forceFill(['email_verified_at' => now()]);
    expect($email->shouldSend($user, 'mail'))->toBeTrue();
});

it('sends no reset link, with the usual answer', function (User $user): void {
    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors()->assertSessionHas('status', RESET_ANSWER);
    Notification::assertNothingSent();
    $this->assertDatabaseCount('password_reset_tokens', 0);
})->with('accounts without a reset link');

it('accepts no reset link either', function (User $user): void {
    $token = Password::broker()->createToken($user);
    $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'Reset-Password-42!', 'password_confirmation' => 'Reset-Password-42!'])
        ->assertSessionHasErrors(['email' => 'This reset link is invalid or has expired. Request a new link.']);
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with('accounts without a reset link');

it('still helps an ordinary person who has not verified yet, and a working administrator', function (): void {
    foreach ([User::factory()->unverified()->create(), User::factory()->pendingEmail('new@example.test')->create(), administratorFixture()] as $user) {
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status', RESET_ANSWER);
        Notification::assertSentTo($user, ResetAccountPassword::class);
    }
});

it('offers no forced password reset for an address nobody has verified', function (Closure $account, bool $allowed): void {
    expect(administratorFixture()->can('requirePasswordReset', $account()->fresh()))->toBe($allowed);
})->with([
    [fn () => User::factory()->needsFirstSignIn()->create(), false],
    [fn () => User::factory()->unverified()->create(), false],
    [fn () => User::factory()->create(), true],
]);

it('does not write to an unverified address when the server deletes its account', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null]);
    $user = User::factory()->unverified()->create();
    $this->artisan('account:delete', ['email' => $user->email])
        ->expectsConfirmation("Delete the account of {$user->email} now? This cannot be undone.", 'yes')->assertSuccessful();
    Notification::assertNothingSent();
});
