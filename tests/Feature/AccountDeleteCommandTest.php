<?php

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Erasing ends sessions, which needs them in the database as in production.
    config(['session.driver' => 'database', 'session.connection' => null]);
    Notification::fake();
    Storage::fake('local');
    $this->person = User::factory()->create();
});

function deletionQuestion(User $user): string
{
    return "Delete the account of {$user->email} now? This cannot be undone.";
}

it('erases the account after the operator confirms, however the address is typed', function (): void {
    $email = $this->person->email;

    $this->artisan('account:delete', ['email' => ' '.strtoupper($email).' '])
        ->expectsConfirmation(deletionQuestion($this->person), 'yes')->assertSuccessful();

    expect($this->person->fresh()->anonymized_at)->not->toBeNull()
        ->and($this->person->fresh()->email)->toEndWith('@accounts.invalid')
        ->and(AuditLog::where('target_user_id', $this->person->id)->sole()->event)->toBe(OAuthAuditEvent::AccountDeletionRequested)
        ->and(AuditLog::where('target_user_id', $this->person->id)->sole()->details)->toBe(['by' => 'server command']);
    // The account no longer has the address by the time the queue sends the email.
    Notification::assertSentOnDemand(AccountSecurityChanged::class, fn (AccountSecurityChanged $notice, array $channels, object $to): bool => $notice->change === AccountChange::AccountDeleted
        && $to->routes['mail'] === $email);
});

it('changes nothing without a yes', function (): void {
    $this->artisan('account:delete', ['email' => $this->person->email])
        ->expectsConfirmation(deletionQuestion($this->person), 'no')->assertFailed();

    expect($this->person->fresh()->anonymized_at)->toBeNull()->and($this->person->fresh()->deletion_requested_at)->toBeNull();
    Notification::assertNothingSent();
});

it('erases an account that is already waiting for deletion', function (): void {
    $this->person->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(30)])->save();

    $this->artisan('account:delete', ['email' => $this->person->email])
        ->expectsConfirmation(deletionQuestion($this->person), 'yes')->assertSuccessful();

    expect($this->person->fresh()->anonymized_at)->not->toBeNull();
});

it('refuses an unknown address', function (): void {
    $this->artisan('account:delete', ['email' => 'unknown@example.test'])
        ->expectsOutput('No account uses this address.')->assertFailed();
});

it('refuses an administrator', function (): void {
    $administrator = administratorFixture();

    $this->artisan('account:delete', ['email' => $administrator->email])
        ->expectsOutput('This account is an administrator. Another administrator has to suspend it first in Administration → Users.')->assertFailed();

    expect($administrator->fresh()->anonymized_at)->toBeNull();
});

it('erases an administrator once another one has suspended them', function (): void {
    $administrator = administratorFixture();
    $administrator->forceFill(['suspended_at' => now()])->save();

    $this->artisan('account:delete', ['email' => $administrator->email])
        ->expectsConfirmation(deletionQuestion($administrator), 'yes')->assertSuccessful();

    expect($administrator->fresh()->anonymized_at)->not->toBeNull()->and($administrator->fresh()->is_admin)->toBeFalse();
});

it('refuses a person who still has an app', function (): void {
    $developer = User::factory()->create(['is_developer' => true]);
    oauthClientFixture($developer);

    $this->artisan('account:delete', ['email' => $developer->email])
        ->expectsOutput('This person still has apps. Delete them first in Administration → Applications.')->assertFailed();

    expect($developer->fresh()->anonymized_at)->toBeNull();
});

it('warns that a suspended address can register again', function (): void {
    $this->person->forceFill(['suspended_at' => now()])->save();

    $this->artisan('account:delete', ['email' => $this->person->email])
        ->expectsOutput('This account is suspended. After deleting it, the same address can register again.')
        ->expectsConfirmation(deletionQuestion($this->person), 'yes')->assertSuccessful();
});
