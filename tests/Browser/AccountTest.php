<?php

use App\Enums\AccountExportStatus;
use App\Models\AccountExport;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create(['name' => 'Maya Haddad']);
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
});

// The test server cannot receive files; ProfileTest covers what happens to a photo.
it('keeps two-factor authentication and sessions in separate cards', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);

    openStill('/account')->assertCount('[aria-labelledby="two-factor-title"] .button', 1)
        ->assertSeeIn('[aria-labelledby="two-factor-title"]', 'Turn on')
        ->click('[aria-labelledby="sessions-title"] .button')->assertPathIs('/account/sessions')->assertSee('Active sessions')->assertNoSmoke();
});

it('saves the name and keeps showing it', function (): void {
    openStill('/account/profile')->fill('name', 'Maya Nasser')->press('Save profile')
        ->assertSee('Your profile has been updated.')->assertValue('name', 'Maya Nasser')->assertNoSmoke();

    expect($this->user->fresh()->name)->toBe('Maya Nasser');
});

it('shows a chosen photo before it is saved', function (): void {
    $page = openStill('/account/profile')->assertMissing('.image-upload canvas');
    $page->attach('avatar', realpath(base_path('public/favicon.ico')))->assertVisible('.image-upload canvas.avatar')->assertNoSmoke();

    expect($this->user->fresh()->avatar_path)->toBeNull();
});

it('describes every state of an export', function (): void {
    foreach (['Pending', 'Ready', 'Failed', 'Expired'] as $status) {
        AccountExport::create(['user_id' => $this->user->id, 'status' => constant(AccountExportStatus::class.'::'.$status),
            'expires_at' => $status === 'Expired' ? now()->subDay() : now()->addDay(), 'completed_at' => $status === 'Ready' ? now() : null]);
    }

    openStill('/account/export')->assertSee('Being prepared. We will email you when it is ready.')
        ->assertSee('Ready. Available until')->assertSee('You can ask again one hour after this request.')
        ->assertSee('This file is no longer available.')
        // Only the finished one can be downloaded.
        ->assertScript('[...document.querySelectorAll("a")].filter((link) => link.textContent.trim() === "Download JSON").length', 1)
        ->assertDontSee('No exports requested yet.')->assertNoSmoke();
});

it('keeps the badge beside the title and the download at the left on a phone', function (int $width): void {
    foreach (['Pending', 'Ready'] as $status) {
        AccountExport::create(['user_id' => $this->user->id, 'status' => constant(AccountExportStatus::class.'::'.$status),
            'expires_at' => now()->addDay(), 'completed_at' => $status === 'Ready' ? now() : null]);
    }

    openStill('/account/export')->resize($width, 800)->assertCount('.record', 2)
        // The badge's middle lies within the height of the title text.
        ->assertScript("[...document.querySelectorAll('.record__title')].every((title) => { const text = title.firstElementChild.getBoundingClientRect(); const badge = title.querySelector('.badge').getBoundingClientRect(); const middle = (badge.top + badge.bottom) / 2; return badge.left >= text.right && middle > text.top && middle < text.bottom; })")
        ->assertScript("(() => { const side = document.querySelector('.record__side'); return Math.round(side.firstElementChild.getBoundingClientRect().left) === Math.round(side.closest('.record').getBoundingClientRect().left); })()")
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
})->with([375, 320]);

it('disconnects an app that is no longer available', function (): void {
    $client = oauthClientFixture($this->user);
    $client->forceFill(['name' => 'Notes', 'revoked' => true])->save();
    $consent = Consent::create(['user_id' => $this->user->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'granted_at' => now()]);

    $page = openStill('/account/connected-apps')->assertSee('Notes')
        ->assertSee('Today at')->assertDontSee('You cannot sign in with this app right now.')
        ->click('.badge-note__button')->assertSee('You cannot sign in with this app right now. You can still disconnect it.')
        ->press('Disconnect app')->assertSee('Disconnect Notes?')->assertScript('document.activeElement.name', 'confirm')
        // The wrong text keeps the button off, also when Enter is pressed.
        ->type('confirm', 'notes')->keys('confirm', 'Enter')->assertScript('document.querySelector(".dialog [type=submit]").disabled')
        ->keys('confirm', 'Escape')->assertDontSee('Disconnect Notes?')->assertScript('document.activeElement.textContent.trim()', 'Disconnect app');
    expect($consent->fresh()->revoked_at)->toBeNull();

    $page->press('Disconnect app')->assertValue('confirm', '')->type('confirm', 'Notes')->click('.dialog [type=submit]')
        ->assertSee('No connected apps yet.')->assertNoSmoke();

    expect($consent->fresh()->revoked_at)->not->toBeNull();
});

it('revokes another session but offers no such button for this one', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);
    DB::table('sessions')->insert(['id' => 'another-session', 'user_id' => $this->user->id, 'ip_address' => '192.0.2.14',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0', 'payload' => '', 'last_activity' => now()->timestamp]);

    // Sessions stored in the database start empty: the list opens, the first attempt asks for the password.
    openStill('/account/sessions')->assertSee('192.0.2.14')->assertCount('.record button', 1)
        ->press('Revoke session')->assertSee('Revoke this session?')->click('.dialog [type=submit]')
        ->assertSee('Confirm your password')->fill('password', 'password')->press('Continue')
        ->assertPathIs('/account/sessions')->assertSee('Nothing has changed yet')->assertSee('192.0.2.14')
        ->press('Revoke session')->click('.dialog [type=submit]')
        ->assertDontSee('192.0.2.14')->assertNoSmoke();

    expect(DB::table('sessions')->where('id', 'another-session')->exists())->toBeFalse();
});

it('does not offer deletion to an administrator', function (): void {
    $this->user->forceFill(['is_admin' => true])->save();

    openStill('/account/deletion')->assertSee('Administrators cannot delete their own account.')
        ->assertMissing('.panel form')->assertDontSee('What happens next')->assertNoSmoke();
});

it('cancels a pending deletion after signing in', function (): void {
    config(['session.driver' => 'database', 'session.connection' => null, 'session.table' => 'sessions']);
    $this->user->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(14)])->save();
    auth()->forgetGuards();

    openStill('/login')->fill('email', $this->user->email)->fill('password', 'password')->keys('password', 'Enter')
        ->assertSee('Your account is closed.')->assertMissing('#site-nav')
        ->press('Cancel account deletion')
        ->assertPathIs('/login')->assertSee('Use your Aether account to continue.')->assertNoSmoke();

    expect($this->user->fresh()->deletion_requested_at)->toBeNull();
});
