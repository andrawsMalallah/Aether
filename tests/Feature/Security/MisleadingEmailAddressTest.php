<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

// A mail library can read the part in angle brackets as the real recipient. Aether would then send the
// verification link to evil.example and vouch for an address at corp.example.
const MISLEADING_ADDRESS = '"<attacker@evil.example>"@corp.example';
const INVALID_ADDRESS_MESSAGE = 'The email field must be a valid email address.';

beforeEach(fn () => Notification::fake());

function newAccountDetails(string $email): array
{
    return ['name' => 'New person', 'email' => $email, 'password' => 'New-Password-42!', 'password_confirmation' => 'New-Password-42!', 'terms' => '1'];
}

it('refuses to register a misleading address', function (): void {
    $this->post('/register', newAccountDetails(MISLEADING_ADDRESS))
        ->assertSessionHasErrors(['email' => INVALID_ADDRESS_MESSAGE]);
    expect(User::count())->toBe(0);
    Notification::assertNothingSent();
});

it('refuses to change to a misleading address', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->put('/settings/email', ['email' => MISLEADING_ADDRESS, 'current_password' => 'password'])
        ->assertSessionHasErrors(['email' => INVALID_ADDRESS_MESSAGE]);
    expect($user->fresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
});

it('refuses a misleading address when asking for a reset link', function (): void {
    $this->post('/forgot-password', ['email' => MISLEADING_ADDRESS])
        ->assertSessionHasErrors(['email' => INVALID_ADDRESS_MESSAGE]);
});

it('refuses a misleading address when resetting a password', function (): void {
    // The exact message matters: an invalid token also reports its error under the email field.
    $this->post('/reset-password', [...newAccountDetails(MISLEADING_ADDRESS), 'token' => 'unused'])
        ->assertSessionHasErrors(['email' => INVALID_ADDRESS_MESSAGE]);
});

it('still accepts ordinary addresses with punctuation', function (string $email): void {
    $this->post('/register', newAccountDetails($email))->assertSessionHasNoErrors();
    expect(User::sole()->email)->toBe($email);
})->with(['first.last+tag@example.com', "o'brien@example.com"]);
