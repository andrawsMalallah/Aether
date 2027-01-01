<?php

use App\Enums\SetupStep;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('names the one thing an account still has to do', function (Closure $account, ?SetupStep $expected): void {
    expect($account()->fresh()->nextSetupStep())->toBe($expected);
})->with([
    'a temporary password' => [fn () => User::factory()->needsFirstSignIn()->create(), SetupStep::Credentials],
    'a temporary address' => [fn () => User::factory()->unverified()->create(['must_change_email' => true]), SetupStep::Credentials],
    'a temporary address, with the new one waiting' => [fn () => User::factory()->unverified()->pendingEmail('new@example.test')->create(['must_change_email' => true]), SetupStep::VerifyEmail],
    'an address that was never verified' => [fn () => User::factory()->unverified()->create(), SetupStep::VerifyEmail],
    'a verified address and a waiting change' => [fn () => User::factory()->pendingEmail('new@example.test')->create(), SetupStep::VerifyEmail],
    'an administrator without two-factor' => [fn () => User::factory()->create(['is_admin' => true]), SetupStep::TwoFactor],
    'an administrator who did not finish two-factor' => [fn () => User::factory()->create(['is_admin' => true, 'two_factor_secret' => encrypt('secret')]), SetupStep::TwoFactor],
    'an administrator with everything else missing' => [fn () => User::factory()->needsFirstSignIn()->create(['is_admin' => true, 'must_change_email' => true]), SetupStep::Credentials],
    'a finished user' => [fn () => User::factory()->create(), null],
    'a finished administrator' => [fn () => administratorFixture(), null],
]);

it('never lets a form set what the account still has to do', function (): void {
    foreach (['must_change_password', 'must_change_email', 'two_factor_replacement_secret'] as $column) {
        expect((new User)->isFillable($column))->toBeFalse();
    }
    expect((new User)->getHidden())->toContain('two_factor_replacement_secret');
});
