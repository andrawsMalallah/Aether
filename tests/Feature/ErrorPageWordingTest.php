<?php

use App\Models\User;
use App\Support\ErrorWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

it('says how long to wait after too many requests', function (array $headers, string $description): void {
    expect(ErrorWording::for(429, $headers)['description'])->toBe('Too many requests. '.$description);
})->with([
    'seconds' => [['Retry-After' => 42], 'Try again in less than a minute.'],
    'one minute' => [['Retry-After' => 60], 'Try again in 1 minute.'],
    'part of a minute counts as a whole one' => [['Retry-After' => 61], 'Try again in 2 minutes.'],
    'most of an hour' => [['Retry-After' => 3540], 'Try again in 59 minutes.'],
    'a whole hour' => [['Retry-After' => 3600], 'Try again in an hour.'],
    'not said' => [[], 'Wait a moment and try again.'],
]);

it('tells a person who registers too often when to come back', function (): void {
    foreach (range(1, 10) as $attempt) {
        $this->post('/register', [], inertiaHeaders());
    }

    $response = $this->post('/register', [], inertiaHeaders())->assertStatus(429);

    expect(inertiaProps($response)['description'])->toBe('Too many requests. Try again in an hour.');
});

it('says that an emailed link no longer works, not that the person lacks permission', function (Closure $link): void {
    $user = User::factory()->create(['pending_email' => 'new@example.com', 'pending_email_requested_at' => now()]);

    $response = $this->actingAs($user)->get($link($user), inertiaHeaders())->assertForbidden();

    expect(inertiaProps($response))->toMatchArray([
        'heading' => 'This link no longer works',
        'description' => 'It has expired or was already replaced. Ask Aether to send you a new one.',
    ]);
})->with([
    'an expired email verification link' => [fn (User $user) => URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)])],
    'an expired email change link' => [fn (User $user) => URL::temporarySignedRoute('account.email.verify', now()->subMinute(), ['user' => $user->id, 'hash' => sha1('new@example.com')])],
    'a changed link' => [fn (User $user) => URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['user' => $user->id, 'hash' => sha1('new@example.com')]).'x'],
    'a link for a request that was replaced' => [fn (User $user) => URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['user' => $user->id, 'hash' => sha1('older@example.com')])],
]);
