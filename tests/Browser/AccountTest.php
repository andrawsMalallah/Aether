<?php

use App\Enums\AccountExportStatus;
use App\Models\AccountExport;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create(['name' => 'Maya Haddad']);
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
});

// The test server cannot receive files; ProfileTest covers what happens to a photo.
it('keeps two-factor authentication and sessions in separate cards', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);

    openStill('/overview')->assertCount('[aria-labelledby="two-factor-title"] .button', 1)
        ->assertSeeIn('[aria-labelledby="two-factor-title"]', 'Turn on')
        ->click('[aria-labelledby="sessions-title"] .button')->assertPathIs('/security/sessions')->assertSee('Devices signed in to your account')->assertNoSmoke();
});

it('saves the name and keeps showing it', function (): void {
    openStill('/settings/profile')->fill('name', 'Maya Nasser')->press('Save profile')
        ->assertSee('Your profile has been updated.')->assertValue('name', 'Maya Nasser')->assertNoSmoke();

    expect($this->user->fresh()->name)->toBe('Maya Nasser');
});

it('sets the photo to the right of the fields, and shows a chosen one before it is saved', function (int $width, bool $beside): void {
    $place = $beside ? 'fields.right < photo.left && photo.top < fields.bottom && photo.bottom > fields.top' : 'photo.bottom <= fields.top';
    $layout = "(() => { const photo = document.querySelector('.profile-split__photo .avatar:not([hidden])').getBoundingClientRect(); const fields = document.querySelector('.profile-split__fields').getBoundingClientRect(); return {$place}; })()";

    $page = openStill('/settings/profile')->resize($width, 900)->assertMissing('.profile-split canvas')
        // Initials stand in until there is a photo.
        ->assertVisible('.profile-split__photo .avatar--initials')->assertPresent('.profile-split__fields input[name="avatar"]')
        ->assertPresent('.profile-split__fields input[name="name"]')->assertPresent('.profile-split__actions button[type="submit"]')->assertScript($layout);
    // The line between the two sides runs from the top of the name box to the bottom of the file box.
    if ($beside) {
        $page->assertScript("(() => { const side = document.querySelector('.profile-split__photo'); const line = getComputedStyle(side, '::before'); const start = side.getBoundingClientRect().top + parseFloat(line.top); const box = (name) => document.querySelector('.profile-split input[name=' + name + ']').getBoundingClientRect(); return Math.abs(start - box('name').top) <= 2 && Math.abs(start + parseFloat(line.height) - box('avatar').bottom) <= 2; })()");
    }
    $page->attach('avatar', realpath(base_path('public/favicon.ico')))->assertVisible('.profile-split__photo canvas.avatar')
        ->assertMissing('.profile-split__photo .avatar--initials')->assertScript($layout)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')->assertNoSmoke();

    expect($this->user->fresh()->avatar_path)->toBeNull();
})->with([[1280, true], [375, false]]);

it('removes the photo after asking, and keeps a name that was not saved yet', function (int $width): void {
    Storage::fake('local');
    $this->user->forceFill(['avatar_path' => UploadedFile::fake()->image('photo.png', 64, 64)->store('avatars', 'local')])->save();
    $photo = '.profile-split__photo img.avatar';

    openStill('/settings/profile')->resize($width, 900)->assertVisible($photo)->fill('name', 'Typed name')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')->assertNoAccessibilityIssues()
        ->press('Remove photo')->assertSee('Aether shows your initials instead.')->press('Cancel')->assertVisible($photo)
        ->press('Remove photo')->click('.dialog [type=submit]')->assertSee('Your photo has been removed.')
        ->assertMissing($photo)->assertVisible('.profile-split__photo .avatar--initials')->assertDontSee('Remove photo')
        ->assertValue('name', 'Typed name')->assertNoSmoke();
    expect($this->user->fresh()->avatar_path)->toBeNull()->and($this->user->fresh()->name)->toBe('Maya Haddad');
})->with([1280, 375]);

it('shows the logo of a checked app on the overview and in the list', function (): void {
    Storage::fake('local');
    $client = oauthClientFixture(User::factory()->create(), true);
    $client->forceFill(['name' => 'Notes', 'verified_at' => now(), 'logo_path' => UploadedFile::fake()->image('logo.png', 48, 48)->store('oauth-client-logos', 'local')])->save();
    Consent::create(['user_id' => $this->user->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'granted_at' => now()]);

    foreach (['/overview', '/security/connected-apps'] as $address) {
        openStill($address)->assertScript('(async () => { const logo = document.querySelector("img.app-logo"); await logo.decode(); return logo.naturalWidth; })()', 48)->assertNoSmoke();
    }
});

it('gives each connected app a card of its own', function (): void {
    foreach (['Notes', 'Calendar'] as $name) {
        $client = oauthClientFixture(User::factory()->create(), true);
        $client->forceFill(['name' => $name, 'verified_at' => now()])->save();
        Consent::create(['user_id' => $this->user->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'granted_at' => now()]);
    }

    openStill('/security/connected-apps')->assertCount('.records--cards > .panel', 2)->assertMissing('.panel .record')
        ->assertScript("(() => { const [first, second] = [...document.querySelectorAll('.records--cards > .panel')]; return second.getBoundingClientRect().top - first.getBoundingClientRect().bottom >= 11 && [first, second].every((card) => parseFloat(getComputedStyle(card).borderBottomWidth) > 0); })()")
        // Each is a slim row: the button stands at the far side of the name, halfway down the card.
        ->resize(1280, 800)->assertScript("[...document.querySelectorAll('.records--cards > .panel')].every((card) => { const edge = card.getBoundingClientRect(); const middle = edge.top + edge.height / 2; const name = card.querySelector('.record__title').getBoundingClientRect(); const button = card.querySelector('button[aria-haspopup]').getBoundingClientRect(); return edge.height <= 110 && button.left >= name.right && button.top < middle && button.bottom > middle; })")
        ->assertSee('Sign you in')->assertSee('Today at')->resize(320, 800)->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->assertNoSmoke();
});

it('describes every state of an export', function (): void {
    foreach (['Pending', 'Ready', 'Failed', 'Expired'] as $status) {
        AccountExport::create(['user_id' => $this->user->id, 'status' => constant(AccountExportStatus::class.'::'.$status),
            'expires_at' => $status === 'Expired' ? now()->subDay() : now()->addDay(), 'completed_at' => $status === 'Ready' ? now() : null]);
    }

    openStill('/security/data')->assertSee('Being prepared. We will email you when it is ready.')
        ->assertSee('Ready. Available until')->assertSee('You can ask again one hour after this request.')
        ->assertSee('This file is no longer available.')
        // Only the finished one can be downloaded.
        ->assertScript('[...document.querySelectorAll("a")].filter((link) => link.textContent.trim() === "Download JSON").length', 1)
        ->assertDontSee('No exports requested yet.')->assertNoSmoke();
});

it('disconnects an app that is no longer available', function (): void {
    $client = oauthClientFixture($this->user);
    $client->forceFill(['name' => 'Notes', 'revoked' => true, 'verified_at' => now()])->save();
    $consent = Consent::create(['user_id' => $this->user->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'granted_at' => now()]);

    $page = openStill('/security/connected-apps')->assertSee('Notes')
        ->assertSee('Today at')->assertDontSee('You cannot sign in with this app right now.')
        ->click('.badge-note__button')->assertSee('You cannot sign in with this app right now. You can still disconnect it.')
        ->click('[aria-label="Disconnect Notes"]')->assertSee('Disconnect Notes?')->assertScript('document.activeElement.name', 'confirm')
        // The wrong text keeps the button off, also when Enter is pressed.
        ->type('confirm', 'notes')->keys('confirm', 'Enter')->assertScript('document.querySelector(".dialog [type=submit]").disabled')
        ->keys('confirm', 'Escape')->assertDontSee('Disconnect Notes?')->assertScript('document.activeElement.textContent.trim()', 'Disconnect');
    expect($consent->fresh()->revoked_at)->toBeNull();

    $page->click('[aria-label="Disconnect Notes"]')->assertValue('confirm', '')->type('confirm', 'Notes')->click('.dialog [type=submit]')
        ->assertSee('No connected apps yet.')->assertNoSmoke();

    expect($consent->fresh()->revoked_at)->not->toBeNull();
});

it('revokes another session but offers no such button for this one', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);
    DB::table('sessions')->insert(['id' => 'another-session', 'user_id' => $this->user->id, 'ip_address' => '192.0.2.14',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0', 'payload' => '', 'last_activity' => now()->timestamp]);

    // Sessions stored in the database start empty: the list opens, the first attempt asks for the password.
    openStill('/security/sessions')->assertSee('192.0.2.14')->assertCount('.record button', 1)
        ->press('Revoke session')->assertSee('Revoke this session?')->click('.dialog [type=submit]')
        ->assertSee('Confirm your password')->fill('password', 'password')->press('Continue')
        ->assertPathIs('/security/sessions')->assertSee('Nothing has changed yet')->assertSee('192.0.2.14')
        ->press('Revoke session')->click('.dialog [type=submit]')
        ->assertDontSee('192.0.2.14')->assertNoSmoke();

    expect(DB::table('sessions')->where('id', 'another-session')->exists())->toBeFalse();
});

it('states the same waiting time wherever account deletion is described', function (): void {
    openStill('/security/data')->assertSee('You get 30 days to change your mind.')->assertNoSmoke();
    openStill('/security/delete-account')->assertSee('You have 30 days to change your mind: sign in')->assertNoSmoke();
    openStill('/terms')->assertSee('cancel within 30 days')->assertSee('within 37 days')->assertNoSmoke();
    openStill('/privacy')->assertSee('cancel within 30 days')->assertSee('within 37 days')->assertNoSmoke();
});

it('tells an administrator in a dialog that their account cannot be deleted', function (): void {
    $this->user->forceFill(['is_admin' => true, 'two_factor_secret' => encrypt('browser-only'), 'two_factor_confirmed_at' => now()])->save();

    openStill('/security/data')->assertDontSee('Administrators cannot delete their own account.')
        ->click('.panel--danger .button')->assertSeeIn('.dialog', 'Administrators cannot delete their own account.')
        ->assertPathIs('/security/data')->assertCount('.dialog button', 1)
        ->press('Close')->assertDontSee('Administrators cannot delete their own account.')
        ->assertScript('document.activeElement.textContent.trim()', 'Delete account')->assertNoSmoke();
});

it('cancels a pending deletion after signing in', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);
    $this->user->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(30)])->save();
    auth()->forgetGuards();

    openStill('/login')->fill('email', $this->user->email)->fill('password', 'password')->keys('password', 'Enter')
        ->assertSee('Your account is closed.')->assertMissing('#site-nav')
        ->press('Cancel account deletion')
        ->assertPathIs('/login')->assertSee('Use your Aether account to continue.')->assertNoSmoke();

    expect($this->user->fresh()->deletion_requested_at)->toBeNull();
});

it('shows the cards of Overview in their order', function (): void {
    openStill('/overview')->assertScript("[...document.querySelectorAll('.grid--halves h2')].map((title) => title.textContent.trim()).join()", 'Connected apps,Profile,Sessions,Two-factor authentication,Your data');
});
