<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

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

    $page = openStill(route('admin.apps.show', $machine))->click('Approve Machine application')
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
