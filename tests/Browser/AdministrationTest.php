<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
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

it('names missing people and applications in the audit log', function (): void {
    DB::table('audit_logs')->insert([
        ['event' => 'historical.event', 'user_id' => 99999, 'client_id' => null, 'created_at' => now()],
        ['event' => 'client.restored', 'user_id' => null, 'client_id' => '01a2b327-0b07-7337-a7c0-a9270e64ef1d', 'created_at' => now()],
    ]);

    openStill('/admin/audit')->assertSee('historical.event')->assertSee('Unavailable user (ID 99999)')->assertSee('No application recorded')
        ->assertSee('No user recorded')->assertSee('Unavailable application · 01a2b327-0b07-7337-a7c0-a9270e64ef1d')->assertNoSmoke();
});

it('keeps the short approve button on the line of the logo and name', function (int $width): void {
    $machine = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $machine->forceFill(['name' => 'A calendar with quite a long name', 'app_type' => OAuthAppType::Machine, 'status' => OAuthClientStatus::Testing, 'grant_types' => ['client_credentials'], 'redirect_uris' => []])->save();
    $layout = "(() => { const box = (part) => document.querySelector('.page-header ' + part).getBoundingClientRect(); const row = box('.page-header__row'); const title = box('h1'); const button = box('.button'); return { beside: button.left >= title.right && button.top < title.bottom, right: Math.round(row.right - button.right), above: button.top < title.top - 7 }; })()";

    $found = openStill(route('admin.apps.show', $machine))->resize($width, 800)->assertScript("document.querySelector('.page-header .button').textContent.trim()", 'Approve')->script($layout);

    expect($found['beside'])->toBeTrue()->and($found['right'])->toBe(0)->and($found['above'])->toBeFalse();
})->with([375, 320]);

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
    ['/admin/audit', ['#', 'Action', 'Time (UTC)', 'Actor', 'Application']],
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

    $page->click('[aria-label="Delete Notes"]')->assertSee('This cannot be undone.')->type('confirm', 'Notes')->click('.dialog [type=submit]')
        ->assertSee('Application deleted.')->assertSeeIn('.table tbody tr', 'Revoked')->assertPathIs('/admin/apps')
        ->assertPresent('.table__actions button[disabled][aria-label="Delete Notes: not available"]')->assertNoSmoke();
    expect($client->fresh()->revoked)->toBeTrue();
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
        ->assertPresent('[aria-label="Deactivate Sara Haddad: not set up yet"][aria-disabled="true"]')
        ->hover('[aria-label="Deactivate Sara Haddad: not set up yet"]')
        ->assertScript("getComputedStyle(document.querySelector('[aria-label=\"Deactivate Sara Haddad: not set up yet\"] .tooltip')).visibility", 'visible')
        ->click('[aria-label="View Sara Haddad"]')->assertPathIs('/admin/users/'.$person->id)->assertNoSmoke();
});

it('pairs the parts of each audit entry on a phone', function (int $width): void {
    DB::table('audit_logs')->insert(['event' => 'historical.event', 'user_id' => $this->administrator->id, 'client_id' => null, 'created_at' => now()]);
    $layout = "(() => { const [, action, time, actor, application] = [...document.querySelector('.table tbody tr').children].map((cell) => cell.getBoundingClientRect()); const level = (first, second) => Math.abs(first.top - second.top) <= 1 && second.left >= first.right; return level(action, time) && level(actor, application) && actor.top >= action.bottom && document.documentElement.scrollWidth <= document.documentElement.clientWidth; })()";

    openStill('/admin/audit')->resize($width, 800)->assertScript($layout)->assertNoSmoke();
})->with([375, 320]);

it('names the application of an audit entry without its client ID', function (): void {
    $client = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $client->forceFill(['name' => 'Notes'])->save();
    DB::table('audit_logs')->insert(['event' => 'historical.event', 'user_id' => null, 'client_id' => $client->id, 'created_at' => now()]);

    openStill('/admin/audit')->assertSeeIn('.table tbody tr', 'Notes')->assertDontSee($client->id)->assertNoSmoke();
});

it('leaves the same space on both sides of each page button', function (int $width): void {
    User::factory()->count(16)->create();
    // What is seen: from the edge of the button to the word on one side and to the drawn arrow on the other.
    $uneven = "[...document.querySelectorAll('.pagination .button')].map((button) => { const word = document.createRange(); word.selectNodeContents([...button.childNodes].find((node) => node.nodeType === 3 && node.textContent.trim())); const parts = [word.getBoundingClientRect(), button.querySelector('.icon path').getBoundingClientRect()]; const edge = button.getBoundingClientRect(); return Math.abs((Math.min(...parts.map((part) => part.left)) - edge.left) - (edge.right - Math.max(...parts.map((part) => part.right)))); })";

    openStill('/admin/users')->resize($width, 900)->assertCount('.pagination .button', 2)
        ->assertScript("{$uneven}.every((difference) => difference <= 2)")->assertNoSmoke();
})->with([1280, 375]);
