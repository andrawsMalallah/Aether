<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('lists each application with its owner and what an administrator can do to it', function (): void {
    $owner = User::factory()->create(['name' => 'Ada Owner', 'is_developer' => true]);
    $client = oauthClientFixture($owner, true);

    $this->actingAs(administratorFixture())->get('/admin/apps')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('applications.data.0.owner', 'Ada Owner')
            ->where('applications.data.0.canRevokeTokens', true)->where('applications.data.0.canDelete', true));
    $client->forceFill(['revoked' => true])->save();
    $this->get('/admin/apps')->assertInertia(fn (Assert $page) => $page
        ->where('applications.data.0.canRevokeTokens', false)->where('applications.data.0.canDelete', false));
});

it('lets only a confirmed administrator delete an application, and only when asked to', function (): void {
    $client = oauthClientFixture(User::factory()->create(['is_developer' => true]), true);
    $url = route('admin.apps.destroy', $client);

    $this->delete($url, ['confirm' => true])->assertRedirect('/login');
    $this->actingAs(User::factory()->create(['is_developer' => true]))->delete($url, ['confirm' => true])->assertForbidden();
    $this->actingAs(administratorFixture())->delete($url, ['confirm' => true])->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->delete($url)->assertSessionHasErrors('confirm');
    expect($client->fresh()->revoked)->toBeFalse()->and(AuditLog::count())->toBe(0);
});

it('deletes an application for good while keeping its record', function (): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($owner, true);
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $owner, $client)))->assertOk()->json();
    $admin = administratorFixture();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->delete(route('admin.apps.destroy', $client), ['confirm' => true])->assertRedirect()->assertSessionHas('status');

    expect($client->fresh()->revoked)->toBeTrue()->and(oauthBearerWorks($tokens['access_token']))->toBeFalse();
    $audit = AuditLog::where('event', OAuthAuditEvent::ClientDeleted)->sole();
    expect($audit->user_id)->toBe($admin->id)->and($audit->client_id)->toBe($client->id);
    $this->actingAs($admin)->delete(route('admin.apps.destroy', $client), ['confirm' => true])->assertForbidden();
});

it('leaves applications set up by the operator alone', function (): void {
    // A web app without a secret is not one the developer portal can manage.
    $client = oauthClientFixture(User::factory()->create(['is_developer' => true]));
    $client->forceFill(['app_type' => OAuthAppType::Web])->save();

    $this->actingAs(administratorFixture())->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->delete(route('admin.apps.destroy', $client), ['confirm' => true])->assertForbidden();
    expect($client->fresh()->revoked)->toBeFalse();
});
