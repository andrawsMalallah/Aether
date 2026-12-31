<?php

use App\Models\User;
use App\Notifications\EmailChangeRequested;
use App\Notifications\VerifyChangedEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('returns account validation errors to the profile after an avatar request', function (string $endpoint, array $attributes, string $errorField): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['_previous' => ['url' => url('/settings/avatar')]])
        ->put($endpoint, $attributes)
        ->assertRedirect('/settings/profile')
        ->assertSessionHasErrors($errorField);
})->with([
    'profile' => ['/settings/profile', ['name' => ''], 'name'],
    'password' => ['/settings/password', ['current_password' => 'wrong'], 'current_password'],
    'email' => ['/settings/email', ['email' => 'invalid'], 'email'],
]);

it('returns a successful profile update to the profile after an avatar request', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['_previous' => ['url' => url('/settings/avatar')]])
        ->put('/settings/profile', ['name' => 'Updated owner'])
        ->assertRedirect('/settings/profile')->assertSessionHas('status');
});

it('updates the authenticated profile and keeps ownership fields protected', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->from('/settings/profile')->put('/settings/profile', ['name' => 'Updated owner', 'email' => 'attacker@example.com', 'is_admin' => true])
        ->assertRedirect('/settings/profile');
    expect($user->fresh()->name)->toBe('Updated owner')->and($user->fresh()->email)->toBe($user->email);
    $other = User::factory()->create();
    expect(Gate::forUser($user)->allows('update', $other))->toBeFalse()
        ->and(Gate::forUser($user)->allows('view', $other))->toBeFalse();
});

it('validates profile fields and stores avatars privately under generated names', function (): void {
    Storage::fake('local');
    $user = User::factory()->create();
    $this->actingAs($user)->put('/settings/profile', ['name' => 'Owner', 'avatar' => UploadedFile::fake()->image('untrusted-name.jpg')])->assertRedirect();
    $path = $user->fresh()->avatar_path;
    expect($path)->toStartWith('avatars/')->not->toContain('untrusted-name');
    Storage::disk('local')->assertExists($path);
    $this->get('/settings/avatar')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->put('/settings/profile', ['name' => [], 'avatar' => UploadedFile::fake()->create('script.svg', 10, 'image/svg+xml')])
        ->assertSessionHasErrors(['name', 'avatar']);
    $this->put('/settings/profile', ['name' => 'Owner', 'avatar' => UploadedFile::fake()->image('big.jpg')->size(2049)])
        ->assertSessionHasErrors('avatar');
});

it('does not serve another account avatar', function (): void {
    Storage::fake('local');
    $user = User::factory()->create();
    $this->actingAs($user)->get('/settings/avatar')->assertNotFound();
    $this->post('/logout');
    $this->get('/settings/avatar')->assertRedirect('/login');
});

it('requires the current password and rejects breached replacement passwords', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->put('/settings/password', ['current_password' => 'wrong', 'password' => 'New-Password-42!', 'password_confirmation' => 'New-Password-42!'])
        ->assertSessionHasErrors('current_password');
    $this->put('/settings/password', ['current_password' => 'password', 'password' => 'password123', 'password_confirmation' => 'password123'])
        ->assertSessionHasErrors('password');
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('changes the password and revokes other sessions and pending email changes', function (): void {
    $user = User::factory()->create(['pending_email' => 'pending@example.com', 'pending_email_requested_at' => now()]);
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    $this->actingAs($user)->put('/settings/password', ['current_password' => 'password', 'password' => 'New-Password-42!', 'password_confirmation' => 'New-Password-42!'])->assertRedirect();
    expect(Hash::check('New-Password-42!', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->pending_email)->toBeNull();
    $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
    $this->assertAuthenticatedAs($user);
});

it('retains the current email until the new address is verified and notifies both addresses', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user)->put('/settings/email', ['email' => ' NEW@EXAMPLE.COM ', 'current_password' => 'password'])->assertRedirect();
    expect($user->fresh()->email)->toBe($user->email)
        ->and($user->fresh()->pending_email)->toBe('new@example.com')
        ->and($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Notification::assertSentTo($user, EmailChangeRequested::class);
    Notification::assertSentOnDemand(VerifyChangedEmail::class, function (VerifyChangedEmail $notification, array $channels, object $notifiable) use ($user): bool {
        expect($notifiable->routes['mail'])->toBe('new@example.com');
        $this->get($notification->toMail($notifiable)->actionUrl)->assertRedirect('/settings/profile');

        return $notification->userId === $user->id;
    });
    expect($user->fresh()->email)->toBe('new@example.com')
        ->and($user->fresh()->pending_email)->toBeNull()
        ->and($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('rejects email changes without reauthentication', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user)->put('/settings/email', ['email' => 'new@example.com', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
    Notification::assertNothingSent();
    expect($user->fresh()->pending_email)->toBeNull();
});

it('says that the new address is already the current one', function (): void {
    Notification::fake();
    $user = User::factory()->create(['email' => 'owner@example.com']);
    $this->actingAs($user)->put('/settings/email', ['email' => ' Owner@Example.com ', 'current_password' => 'password'])
        ->assertSessionHasErrors(['email' => 'This is already your email address.']);
    Notification::assertNothingSent();
});

// A different answer would let any signed-in person check which addresses have an account.
it('answers the same for an address another account uses, but sends that address nothing', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    $taken = User::factory()->create(['email' => 'taken@example.com']);
    $answer = fn (string $email): array => [
        'redirect' => $this->actingAs($user)->put('/settings/email', ['email' => $email, 'current_password' => 'password'])
            ->assertSessionHasNoErrors()->headers->get('Location'),
        'message' => session('status'),
        'waiting for' => $user->fresh()->pending_email,
    ];

    $free = $answer('free@example.com');
    $used = $answer($taken->email);

    expect($used['redirect'])->toBe($free['redirect'])->and($used['message'])->toBe($free['message'])
        ->and($used['waiting for'])->toBe($taken->email);
    Notification::assertSentOnDemandTimes(VerifyChangedEmail::class, 1);
    Notification::assertSentToTimes($user, EmailChangeRequested::class, 2);
});

it('rejects another user confirmation link and expired or superseded email requests', function (): void {
    $user = User::factory()->create(['pending_email' => 'new@example.com', 'pending_email_requested_at' => now()]);
    $other = User::factory()->create();
    $url = URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['user' => $user->id, 'hash' => sha1('new@example.com')]);
    $this->actingAs($other)->get($url)->assertForbidden();
    $this->actingAs($user);
    $user->forceFill(['pending_email' => 'different@example.com'])->save();
    $this->get($url)->assertForbidden();
    $user->forceFill(['pending_email' => 'new@example.com', 'pending_email_requested_at' => now()->subHours(2)])->save();
    $this->get($url)->assertForbidden();
    expect($user->fresh()->email)->toBe($user->email);
});

it('does not take an email address claimed after a change request', function (): void {
    $user = User::factory()->create(['pending_email' => 'claimed@example.com', 'pending_email_requested_at' => now()]);
    User::factory()->create(['email' => 'claimed@example.com']);
    $url = URL::temporarySignedRoute('account.email.verify', now()->addHour(), ['user' => $user->id, 'hash' => sha1('claimed@example.com')]);
    $this->actingAs($user)->get($url)->assertSessionHasErrors('email');
    expect($user->fresh()->email)->toBe($user->email);
});

it('updates the profile photo from an Inertia form and gives the new photo a new address', function (): void {
    Storage::fake('local');
    $user = User::factory()->create();
    $upload = fn (string $name) => $this
        ->post('/settings/profile', ['_method' => 'put', 'name' => 'Owner', 'avatar' => UploadedFile::fake()->image($name)], inertiaHeaders())
        ->assertRedirect('/settings/profile');
    $photoAddress = fn (): ?string => inertiaProps($this->get('/settings/profile')->assertOk())['user']['avatar_url'];

    $this->actingAs($user);
    expect($photoAddress())->toBeNull();
    $upload('first.jpg');
    $firstAddress = $photoAddress();
    $upload('second.jpg');

    expect($firstAddress)->toStartWith(route('account.avatar'))->and($photoAddress())->not->toBe($firstAddress);
    Storage::disk('local')->assertExists($user->fresh()->avatar_path);
});

it('sends only the allowed user fields to the profile page', function (): void {
    $user = User::factory()->create(['pending_email' => 'new@example.com']);
    $response = $this->actingAs($user)->get('/settings/profile')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Profile')->where('user.pending_email', 'new@example.com'));

    expect(array_keys(inertiaProps($response)['user']))->toBe(['name', 'email', 'pending_email', 'avatar_url', 'two_factor_enabled']);
});

it('removes the photo and its file, for the signed-in person only and after confirmation', function (): void {
    Storage::fake('local');
    [$user, $other] = User::factory()->count(2)->create()->each(fn (User $person) => $person->forceFill([
        'avatar_path' => UploadedFile::fake()->image('photo.jpg')->store('avatars', 'local'),
    ])->save());
    $path = $user->avatar_path;

    $this->delete('/settings/avatar', ['confirm' => true])->assertRedirect('/login');
    $this->actingAs($user)->delete('/settings/avatar')->assertRedirect('/settings/profile')->assertSessionHasErrors('confirm');
    Storage::disk('local')->assertExists($path);

    $this->delete('/settings/avatar', ['confirm' => true])->assertRedirect('/settings/profile')->assertSessionHas('status', 'Your photo has been removed.');
    expect($user->fresh()->avatar_path)->toBeNull()->and($user->fresh()->name)->toBe($user->name)->and($other->fresh()->avatar_path)->not->toBeNull();
    Storage::disk('local')->assertMissing($path)->assertExists($other->avatar_path);
    // A second tab may still show the button.
    $this->delete('/settings/avatar', ['confirm' => true])->assertRedirect('/settings/profile')->assertSessionHasNoErrors();
});
