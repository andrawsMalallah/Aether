<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\User;
use App\Services\Authentication\TwoFactorProof;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Before signing in: ending someone's sessions needs this store, and a later change would lose this session.
    config(['session.driver' => 'database', 'session.connection' => null]);
    $this->administrator = User::factory()->create(['is_admin' => true, 'two_factor_secret' => Crypt::encryptString('browser-only'), 'two_factor_confirmed_at' => now()]);
    $this->actingAs($this->administrator)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
});

it('filters applications and keeps the filters in the address', function (): void {
    $owner = User::factory()->create();
    oauthClientFixture($owner, true)->forceFill(['name' => 'Notes on the web'])->save();
    oauthClientFixture($owner)->forceFill(['name' => 'Notes in the browser'])->save();

    openStill('/admin/apps')->assertSee('Notes on the web')->select('type', 'spa')->press('Apply filters')
        ->assertDontSee('Notes on the web')->assertSee('Notes in the browser')->assertQueryStringHas('type', 'spa')
        ->fill('search', 'nothing like this')->press('Apply filters')->assertSee('No applications match your filters.')
        ->back()->assertSee('Notes in the browser')->assertValue('type', 'spa')->assertValue('search', '')
        ->click('Clear filters')->assertSee('Notes on the web')->assertValue('type', '')->assertNoSmoke();
});

it('keeps what was typed when a filter is refused', function (): void {
    openStill('/admin/audit')->fill('client_id', 'not-an-id')->press('Apply filters')
        ->assertPresent('#client_id[aria-invalid="true"]')->assertValue('client_id', 'not-an-id')->assertNoSmoke();
});

it('suspends an application and restores it, explaining the effects', function (): void {
    $client = oauthClientFixture(confidential: true);

    $page = openStill(route('admin.apps.show', $client))->press('Suspend application')
        ->assertSee('You can restore it later. It then returns to Testing.')
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')
        ->assertSee('This application is suspended.')->assertSee('No owner is assigned.')->assertDontSee('Revoke tokens');
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Suspended);

    $page->press('Restore application')->assertSee('nobody can sign in while this app is Testing')
        ->assertSee('Old tokens stay invalid.')->assertMissing('.dialog input')
        ->click('.dialog [type=submit]')->assertSee('Application restored to Testing.')->assertNoSmoke();
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Testing);
});

it('approves a machine application with the chosen access only', function (): void {
    $machine = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $machine->forceFill(['app_type' => OAuthAppType::Machine, 'status' => OAuthClientStatus::Testing, 'grant_types' => ['client_credentials'], 'redirect_uris' => [], 'allowed_scopes' => []])->save();
    $resource = oauthClientFixture(User::factory()->create(), true);
    $resource->forceFill(['name' => 'Statistics API', 'introspection_client_ids' => []])->save();

    $page = openStill(route('admin.apps.show', $machine))->assertSeeIn('.page-header .button', 'Approve')->click('.page-header .button')
        ->assertSee('Nothing is chosen for you.')->press('Approve and activate')->click('.dialog [type=submit]')
        ->assertPresent('fieldset .field__error');
    expect($machine->fresh()->status)->toBe(OAuthClientStatus::Testing);

    $page->check('scopes[]', 'stats:read')->check('resources[]', $resource->id)->press('Approve and activate')->click('.dialog [type=submit]')
        ->assertSee('Service approved and turned on.')->assertNoSmoke();
    expect($machine->fresh()->status)->toBe(OAuthClientStatus::Live)->and($machine->fresh()->allowed_scopes)->toBe(['stats:read'])
        ->and($resource->fresh()->introspection_client_ids)->toBe([$machine->id]);
});

it('keeps chosen APIs while changing page, and marks what a service had before', function (): void {
    $machine = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $machine->forceFill(['app_type' => OAuthAppType::Machine, 'status' => OAuthClientStatus::Testing, 'grant_types' => ['client_credentials'], 'redirect_uris' => [], 'allowed_scopes' => ['stats:read']])->save();
    $apis = collect(range(1, 13))->map(function (int $number) use ($machine) {
        $api = oauthClientFixture(User::factory()->create(), true);
        $api->forceFill(['name' => "API number {$number}", 'introspection_client_ids' => $number === 13 ? [$machine->id] : []])->save();

        return $api;
    })->sortBy('id')->values();
    [$first, $last] = [$apis->first(), $apis->last()];

    openStill(route('admin.apps.machine.approve.confirm', $machine))->assertSee('APIs it had before')->assertCount('.checkbox .muted', $last->name === 'API number 13' ? 1 : 2)
        ->assertSeeIn('.facts a', $machine->owner->name)->assertCount('input[type=checkbox]:checked', 0)
        ->check('scopes[]', 'stats:read')->check('resources[]', $first->id)->click('.pagination [rel=next]')
        ->assertSee('Also chosen, on other pages: '.$first->name)->assertPresent('input[name="scopes[]"]:checked')
        ->check('resources[]', $last->id)->click('.pagination [rel=prev]')->assertSee('Also chosen, on other pages: '.$last->name)
        ->assertPresent('input[name="resources[]"]:checked')->assertNoAccessibilityIssues()
        ->press('Approve and activate')->assertSee('It can call: '.$first->name.', '.$last->name)->click('.dialog [type=submit]')
        ->assertSee('Service approved and turned on.')->assertNoSmoke();
    $allowed = $apis->filter(fn ($api): bool => in_array($machine->id, $api->fresh()->introspection_client_ids, true))->pluck('id')->values()->all();
    expect($allowed)->toBe([$first->id, $last->id]);
});

it('verifies an app and shows people its name from then on', function (): void {
    $client = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $client->forceFill(['name' => 'Cool Notes'])->save();
    $allowPage = oauthAuthorizeUrl(oauthParameters($client, 'openid email'));
    $person = User::factory()->create();
    // An administrator cannot sign in to apps.
    $signInAs = function (User $user): void {
        auth()->forgetGuards();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    };

    $signInAs($person);
    openStill($allowPage)->assertSee('Continue to client.example')->assertDontSee('Cool Notes')->assertNoSmoke();
    $signInAs($this->administrator);
    openStill('/admin/apps')->select('verification', 'unverified')->press('Apply filters')->assertSee('Cool Notes');
    openStill(route('admin.apps.show', $client))->press('Verify')->assertSee('belong to the people behind client.example')
        ->type('confirm', 'Cool Notes')->click('.dialog [type=submit]')->assertSee('App verified.')->assertSee('Remove verification');
    expect($client->fresh()->verified())->toBeTrue();
    $signInAs($person);
    openStill($allowPage)->assertSee('Continue to Cool Notes')->assertSee('client.example')->assertNoSmoke();
});

it('turns an app into an API and back, and says who loses access', function (): void {
    $client = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $service = oauthClientFixture(confidential: true);
    $service->forceFill(['app_type' => OAuthAppType::Machine])->save();

    $page = openStill(route('admin.apps.show', $client))->press('Turn on API access')
        ->assertSee('Nothing can call it yet')->click('.dialog [type=submit]')->assertSee('This app is now an API.');
    expect($client->fresh()->introspection_client_ids)->toBe([]);

    $client->fresh()->forceFill(['introspection_client_ids' => [$service->id]])->save();
    $page->navigate(route('admin.apps.show', $client))->press('Turn off API access')->assertSee('1 machine app loses its access')
        ->type('confirm', 'Test application')->click('.dialog [type=submit]')->assertSee('This app is no longer an API.')->assertNoSmoke();
    expect($client->fresh()->introspection_client_ids)->toBeNull();
});

it('makes a Live app first-party and warns its owner what ends that', function (): void {
    $developer = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($developer, true);
    $client->forceFill(['status' => OAuthClientStatus::Testing])->save();

    $page = openStill(route('admin.apps.show', $client))->assertSee('Only a Live app')->assertDontSee('Make first-party');
    $client->forceFill(['status' => OAuthClientStatus::Live])->save();

    $page->navigate(route('admin.apps.show', $client))->press('Make first-party')->type('confirm', 'Test application')
        ->click('.dialog [type=submit]')->assertSee('This is now a first-party app.')->assertSee('Remove first-party mark');
    expect($client->fresh()->first_party)->toBeTrue();
    $page->resize(320, 800)->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth');
    auth()->forgetGuards();
    $this->actingAs($developer);
    openStill(route('developer.apps.edit', $client))->assertSee('loses its first-party mark')->assertNoSmoke();
});

it('says where to set up an API when there is none to approve', function (): void {
    $machine = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $machine->forceFill(['app_type' => OAuthAppType::Machine, 'status' => OAuthClientStatus::Testing, 'grant_types' => ['client_credentials'], 'redirect_uris' => [], 'allowed_scopes' => []])->save();

    openStill(route('admin.apps.machine.approve.confirm', $machine))->assertSee('Turn on API access')->click('Choose a web app')
        ->assertPathIs('/admin/apps')->assertQueryStringHas('type', 'web')->assertNoSmoke();
});

it('names missing people and applications in the audit log', function (): void {
    DB::table('audit_logs')->insert([
        ['event' => 'historical.event', 'user_id' => 99999, 'client_id' => null, 'created_at' => now()],
        ['event' => 'client.restored', 'user_id' => null, 'client_id' => '01a2b327-0b07-7337-a7c0-a9270e64ef1d', 'created_at' => now()],
    ]);

    openStill('/admin/audit')->assertSee('historical.event')->assertSee('Unavailable user (ID 99999)')->assertSee('No target recorded')
        ->assertSee('No user recorded')->assertSee('Unavailable application · 01a2b327-0b07-7337-a7c0-a9270e64ef1d')->assertNoSmoke();
});

it('shows each list as a table of fifteen, stacked on a phone', function (string $address, array $columns): void {
    User::factory()->count(16)->create()->each(fn (User $person) => oauthClientFixture($person, true));
    foreach (range(1, 16) as $number) {
        DB::table('audit_logs')->insert(['event' => 'historical.event', 'user_id' => null, 'client_id' => null, 'created_at' => now()]);
    }
    $numbers = "[...document.querySelectorAll('.table tbody .table__number')].map((cell) => cell.textContent.trim()).join()";
    $headings = "[...document.querySelectorAll('.table thead th')].map((cell) => cell.textContent.trim()).join()";

    openStill($address)->resize(1280, 900)->assertCount('.table tbody tr', 15)->assertScript($headings, implode(',', $columns))
        ->assertScript("getComputedStyle(document.querySelector('.table tbody td')).display", 'table-cell')
        ->assertScript($numbers, implode(',', range(1, 15)))
        ->assertSeeIn('.pagination__count', '1–15 of')->assertDisabled('.pagination [rel="prev"]')
        ->click('.pagination [rel="next"]')->assertSeeIn('.pagination__count', '16–')->assertScript("document.querySelector('.table tbody .table__number').textContent.trim()", '16')->assertQueryStringHas('page', '2')
        ->resize(375, 800)->assertScript("getComputedStyle(document.querySelector('.table tbody td')).display", 'block')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')->assertNoSmoke();
})->with([
    ['/admin/apps', ['#', 'Application', 'Type', 'Status', 'Actions']],
    ['/admin/users', ['#', 'Name', 'Role', 'Status', 'Actions']],
    ['/admin/audit', ['#', 'Action', 'Time (UTC)', 'Actor', 'Target']],
]);

it('views, revokes and deletes an application from the icons in its row', function (): void {
    $client = oauthClientFixture(User::factory()->create(['name' => 'Ada Owner', 'is_developer' => true]), true);
    $client->forceFill(['name' => 'Notes'])->save();
    $tip = "(() => { const tip = document.querySelector('[aria-label=\"Delete Notes\"] .tooltip'); const box = tip.getBoundingClientRect(); return getComputedStyle(tip).visibility === 'visible' && box.top >= 0 && box.right <= document.documentElement.clientWidth; })()";

    $page = openStill('/admin/apps')->resize(1280, 900)->assertSeeIn('.table tbody th', 'Ada Owner')->assertCount('.table tbody th a', 0)
        ->hover('[aria-label="Delete Notes"]')->assertScript($tip)
        ->click('[aria-label="View Notes"]')->assertPathIs('/admin/apps/'.$client->id);

    $page = openStill('/admin/apps')->click('[aria-label="Revoke the tokens of Notes"]')->type('confirm', 'Notes')->click('.dialog [type=submit]')
        ->assertSee('Tokens revoked.')->assertPathIs('/admin/apps');

    $page->click('[aria-label="Delete Notes"]')->assertSee('You can restore it on its page for 30 days')->type('confirm', 'Notes')->click('.dialog [type=submit]')
        ->assertSee('Application deleted.')->assertSeeIn('.table tbody tr', 'Deleted')->assertPathIs('/admin/apps')
        ->assertPresent('.table__actions button[disabled][aria-label="Delete Notes: not available"]')->assertNoSmoke();
    expect($client->fresh()->revoked)->toBeTrue();
});

it('deletes and restores an application on its own page', function (): void {
    Notification::fake();
    $owner = User::factory()->create(['name' => 'Ada Owner', 'is_developer' => true]);
    $client = oauthClientFixture($owner, true);
    $client->forceFill(['name' => 'Notes'])->save();

    openStill('/admin/apps/'.$client->id)->press('Delete application')->assertDisabled('.dialog [type=submit]')->fill('confirm', 'Notes')->click('.dialog [type=submit]')
        ->assertSee('Application deleted.')->assertPathIs('/admin/apps/'.$client->id)->assertSee('This app is deleted. You can restore it until')->assertDontSee('First-party app')
        ->press('Restore application')->assertSee('Its old client secret no longer works.')->click('.dialog [type=submit]')
        ->assertSee('Deletion undone.')->assertSee('Suspend application')->assertDontSee('This app is deleted')
        ->click('.facts a')->assertPathIs('/admin/users/'.$owner->id)->assertNoSmoke();
    expect($client->fresh()->revoked)->toBeFalse();
});

it('shows each person with their photo and email, and views them from the row', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('avatars/sara.png', UploadedFile::fake()->image('sara.png', 64, 64)->getContent());
    $person = User::factory()->create(['name' => 'Sara Haddad', 'email' => 'sara@example.com']);
    $person->forceFill(['avatar_path' => 'avatars/sara.png'])->save();
    $row = "[...document.querySelectorAll('.table tbody tr')].find((line) => line.textContent.includes('sara@example.com'))";

    openStill('/admin/users')->resize(1280, 900)->assertCount('.table tbody th a', 0)
        ->assertScript("{$row}.querySelector('th img.avatar').naturalWidth", 64)
        ->assertScript("{$row}.querySelector('th .table__sub').textContent", 'sara@example.com')
        ->hover('[aria-label="Suspend Sara Haddad"]')
        ->assertScript("getComputedStyle(document.querySelector('[aria-label=\"Suspend Sara Haddad\"] .tooltip')).visibility", 'visible')
        ->click('[aria-label="View Sara Haddad"]')->assertPathIs('/admin/users/'.$person->id)->assertNoSmoke();
});

it('suspends and restores a person in a dialog, from the list and from their page', function (): void {
    Notification::fake();
    $person = User::factory()->create(['name' => 'Sara Haddad']);

    $page = openStill('/admin/users')->click('[aria-label="Suspend Sara Haddad"]')->assertDisabled('.dialog [type=submit]')
        ->fill('confirm', 'Sara Haddad')->click('.dialog [type=submit]')->assertSee('Account suspended.')->assertPathIs('/admin/users')
        ->assertVisible('[aria-label="Restore Sara Haddad"]');
    expect($person->fresh()->suspended_at)->not->toBeNull();

    $page->click('[aria-label="View Sara Haddad"]')->assertSee('Cannot sign in')->press('Restore account')->click('.dialog [type=submit]')
        ->assertSee('Account restored.')->assertPathIs('/admin/users/'.$person->id)->assertSee('Force password reset')->assertNoSmoke();
    expect($person->fresh()->suspended_at)->toBeNull();
});

it('closes and opens sign-ups', function (): void {
    $page = openStill('/admin/users')->assertDontSee('Nobody can create an account')->press('Close sign-ups')
        ->assertSee('Everyone who already has an account can still sign in.')->click('.dialog [type=submit]')
        ->assertSee('Sign-ups are closed.')->assertSee('Nobody can create an account')->assertPathIs('/admin/users');
    auth()->logout();
    openStill('/register')->assertSee('Sign-ups are closed')->assertMissing('#email')->assertSee('Sign in')->assertNoSmoke();

    $this->actingAs($this->administrator)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    openStill('/admin/users')->press('Open sign-ups')->click('.dialog [type=submit]')->assertSee('Sign-ups are open again.')
        ->assertDontSee('Nobody can create an account')->assertNoSmoke();
});

it('suspends another administrator, and shows it in the audit log', function (): void {
    Notification::fake();
    $colleague = administratorFixture();
    $colleague->forceFill(['name' => 'Sara Haddad'])->save();

    openStill('/admin/users/'.$colleague->id)->assertDontSee('Force password reset')->press('Suspend account')
        ->assertSee('Aether emails them and all administrators about it.')->fill('confirm', 'Sara Haddad')->click('.dialog [type=submit]')
        ->assertSee('Administrator suspended.')->assertSee('Restore account');
    openStill('/admin/audit')->assertSee('user.suspended')->assertSee('Sara Haddad')->assertSee('127.0.0.1')->assertNoSmoke();
});

it('names the application of an audit entry without its client ID', function (): void {
    $client = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $client->forceFill(['name' => 'Notes'])->save();
    DB::table('audit_logs')->insert(['event' => 'historical.event', 'user_id' => null, 'client_id' => $client->id, 'created_at' => now()]);

    openStill('/admin/audit')->assertSeeIn('.table tbody tr', 'Notes')->assertDontSee($client->id)->assertNoSmoke();
});

it('asks for a code before administration when the session began without one', function (): void {
    $this->administrator->forceFill(['two_factor_recovery_codes' => Crypt::encrypt(json_encode(['first-recovery-code']))])->save();
    $this->withSession([TwoFactorProof::SESSION_KEY => null]);

    openStill('/admin/apps')->assertPathIs('/confirm-two-factor')->assertSee('Administration needs a code once per session.')
        ->assertScript('document.activeElement.id', 'code')
        ->press('Lost your phone? Use a recovery code')->assertScript('document.activeElement.id', 'recovery_code')
        ->fill('recovery_code', 'wrong')->press('Verify')->assertPresent('#recovery_code[aria-invalid="true"]')->assertValue('recovery_code', '')
        ->fill('recovery_code', 'first-recovery-code')->press('Verify')->assertPathIs('/admin/apps')->assertNoSmoke();
});
