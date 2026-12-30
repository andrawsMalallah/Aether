<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

uses(RefreshDatabase::class);

// The fields' own names (avatar, redirect_uris, client_id) mean nothing to the person reading a message.

beforeEach(function (): void {
    $this->user = User::factory()->create(['is_developer' => true]);
    Storage::fake('local');
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
});

it('speaks of a photo in plain words', function (Closure $photo, string $message): void {
    $this->actingAs($this->user)->put('/settings/profile', ['name' => 'Owner', 'avatar' => $photo()])
        ->assertSessionHasErrors(['avatar' => $message]);
})->with([
    'not a picture' => [fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'Choose a JPG, PNG or WebP picture.'],
    'too large' => [fn () => UploadedFile::fake()->image('a.jpg')->size(2049), 'Your photo must be 2 MB or smaller.'],
    'broken on the way' => [fn () => new UploadedFile(__FILE__, 'a.png', 'image/png', UPLOAD_ERR_PARTIAL, true), 'Your photo could not be uploaded. Try again, or choose a smaller picture.'],
]);

it('speaks of a logo in plain words', function (Closure $logo, string $message): void {
    $client = oauthClientFixture($this->user);

    $this->actingAs($this->user)->put(route('developer.apps.update', $client), ['logo' => $logo()])
        ->assertSessionHasErrors(['logo' => $message]);
})->with([
    'not a picture' => [fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'Choose a JPG, PNG or WebP picture.'],
    'too large' => [fn () => UploadedFile::fake()->image('a.jpg')->size(2049), 'The logo must be 2 MB or smaller.'],
    'too many pixels' => [fn () => UploadedFile::fake()->image('a.png', 4097, 10), 'The logo can be at most 4096 × 4096 pixels.'],
    'broken on the way' => [fn () => new UploadedFile(__FILE__, 'a.png', 'image/png', UPLOAD_ERR_PARTIAL, true), 'The logo could not be uploaded. Try again, or choose a smaller picture.'],
]);

it('speaks of an app in the words of its form', function (array $input, string $field, string $message): void {
    $valid = ['app_type' => 'web', 'name' => 'Notes', 'redirect_urls' => 'https://client.example/callback', 'scopes' => ['openid']];

    $this->actingAs($this->user)->post(route('developer.apps.store'), [...$valid, ...$input])
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'no type' => [['app_type' => ''], 'app_type', 'Choose what kind of app it is.'],
    'no name' => [['name' => ''], 'name', 'The app name field is required.'],
    'long homepage' => [['homepage_url' => 'https://client.example/'.str_repeat('a', 250)], 'homepage_url', 'The homepage address field must not be greater than 255 characters.'],
    'no address' => [['redirect_urls' => ''], 'redirect_uris', 'Add at least one return address.'],
    'too many addresses' => [['redirect_urls' => implode("\n", array_map(fn (int $number): string => "https://client.example/{$number}", range(1, 11)))], 'redirect_uris', 'You can add up to 10 return addresses.'],
    'the same address twice' => [['redirect_urls' => "https://client.example/a\nhttps://client.example/a"], 'redirect_uris.0', 'This address is listed twice.'],
    'a very long address' => [['redirect_urls' => 'https://client.example/'.str_repeat('a', 2048)], 'redirect_uris.0', 'This address is too long. Use at most 2048 characters.'],
    'no permissions' => [['scopes' => []], 'scopes', 'Tick at least “Sign you in”.'],
    'sign-in left out' => [['scopes' => ['profile']], 'scopes', 'Tick “Sign you in”. Aether sign-in needs it.'],
]);

it('speaks of new passwords and terms in plain words', function (): void {
    $this->post('/register', ['name' => 'New', 'email' => 'new@example.test', 'password' => 'New-Password-42!', 'password_confirmation' => 'other'])
        ->assertSessionHasErrors(['password' => 'The two passwords do not match.', 'terms' => 'Agree to the terms to continue.']);
    $this->post('/reset-password', ['token' => 't', 'email' => 'new@example.test', 'password' => 'New-Password-42!', 'password_confirmation' => 'other'])
        ->assertSessionHasErrors(['password' => 'The two passwords do not match.']);
    $this->actingAs($this->user)->put('/settings/password', ['current_password' => 'password', 'password' => 'New-Password-42!', 'password_confirmation' => 'other'])
        ->assertSessionHasErrors(['password' => 'The two passwords do not match.']);
});

it('says plainly that a setup code is wrong or incomplete', function (string $code, string $message): void {
    app(EnableTwoFactorAuthentication::class)($this->user);

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('account.two-factor.confirm'), ['code' => $code])->assertSessionHasErrors(['code' => $message]);
})->with([
    'letters' => ['abc', 'Enter the six-digit code.'],
    'nothing' => ['', 'Enter the six-digit code.'],
    'wrong' => ['000000', 'That code is not correct. Try the newest one in your app.'],
]);

it('says plainly that a sign-in code is wrong', function (array $input, string $field, string $message): void {
    app(EnableTwoFactorAuthentication::class)($this->user);
    $this->user->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->post('/login', ['email' => $this->user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');

    $this->post('/two-factor-challenge', $input)->assertSessionHasErrors([$field => $message]);
})->with([
    'from the app' => [['code' => '000000'], 'code', 'That code is not correct. Try the newest one in your app.'],
    'a recovery code' => [['recovery_code' => 'wrong'], 'recovery_code', 'That recovery code is not correct or was already used.'],
]);

it('speaks of the audit filters in the words of their labels', function (array $filters, string $field, string $message): void {
    $this->actingAs(administratorFixture())->get(route('admin.audit.index', $filters))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'dates the wrong way round' => [['from' => '2026-05-02', 'to' => '2026-05-01'], 'to', 'The through date must be on or after the from date.'],
    'part of a client ID' => [['client_id' => 'abc'], 'client_id', 'Enter the full client ID.'],
]);
