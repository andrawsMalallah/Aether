<?php

use App\Actions\Developer\UndeleteApplication;
use App\Enums\ApplicationChange;
use App\Enums\OAuthAppType;
use App\Enums\OAuthAuditEvent;
use App\Enums\OAuthClientStatus;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->freezeSecond();
    $this->owner = User::factory()->create(['is_developer' => true]);
    $this->admin = administratorFixture();
    $this->client = oauthClientFixture($this->owner, true);
    $this->oldSecret = $this->client->plainSecret;
    // Every step may follow a journey through time, so the password is confirmed again for each.
    $this->as = fn (User $user) => $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $this->deleteAsOwner = fn (?OAuthClient $client = null) => ($this->as)($this->owner)
        ->post(route('developer.apps.delete.store', $client ?? $this->client), ['confirm' => true])->assertRedirect(route('developer.apps.index'));
    $this->deleteAsAdmin = fn (?OAuthClient $client = null) => ($this->as)($this->admin)
        ->delete(route('admin.apps.destroy', $client ?? $this->client), ['confirm' => true])->assertRedirect();
    $this->undeleteAsOwner = fn (?OAuthClient $client = null) => ($this->as)($this->owner)
        ->post(route('developer.apps.undelete', $client ?? $this->client), ['confirm' => true]);
    $this->undeleteAsAdmin = fn (?OAuthClient $client = null) => ($this->as)($this->admin)
        ->post(route('admin.apps.undelete', $client ?? $this->client), ['confirm' => true]);
});

/** Whether Aether told the owner about this change of their app. */
function ownerWasTold(User $owner, ApplicationChange $change, string $words): bool
{
    return Notification::sent($owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === $change
        && str_contains(html_entity_decode((string) $notice->toMail($owner)->render()), $words))->count() === 1;
}

describe('restoring a deleted app', function (): void {
    it('brings it back to Testing with a new secret, while the old secret and tokens stay dead', function (): void {
        $tokens = $this->postJson('/oauth/token', oauthExchange($this->client, oauthCode($this, $this->owner, $this->client)))->assertOk()->json();
        ($this->deleteAsOwner)();

        ($this->undeleteAsOwner)()->assertSessionHasNoErrors()->assertRedirect(route('developer.apps.show', $this->client))
            ->assertHeader('Cache-Control', 'no-store, private');

        $restored = $this->client->fresh();
        expect($restored->revoked)->toBeFalse()->and($restored->status)->toBe(OAuthClientStatus::Testing)
            ->and($restored->deleted_at)->toBeNull()->and($restored->deleted_by)->toBeNull()
            ->and($restored->acceptsSecret($this->oldSecret))->toBeFalse()
            ->and(oauthBearerWorks($tokens['access_token']))->toBeFalse();
        $this->get(route('developer.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('secretReady', true));
        $newSecret = $this->post(route('developer.apps.secret.reveal', $this->client))->json('clientSecret');
        expect($restored->acceptsSecret($newSecret))->toBeTrue();
        // Only once, like every secret.
        $this->post(route('developer.apps.secret.reveal', $this->client))->assertJsonPath('clientSecret', null);
        $this->client->plainSecret = $newSecret;
        $this->postJson('/oauth/token', oauthExchange($this->client, oauthCode($this, $this->owner, $this->client)))->assertOk();
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $this->client->id, 'client_secret' => $newSecret, 'refresh_token' => $tokens['refresh_token']])->assertStatus(400);
    });

    it('also ends a secret that was in its last 24 hours', function (): void {
        ($this->as)($this->owner)->post(route('developer.apps.secret.store', $this->client), ['confirm' => true])->assertSessionHasNoErrors();
        expect($this->client->fresh()->acceptsSecret($this->oldSecret))->toBeTrue();
        ($this->deleteAsOwner)();
        ($this->undeleteAsOwner)()->assertSessionHasNoErrors();
        expect($this->client->fresh()->acceptsSecret($this->oldSecret))->toBeFalse()->and($this->client->fresh()->previousSecretWorks())->toBeFalse();
    });

    it('gives no secret to an app that never had one', function (): void {
        $browserApp = oauthClientFixture($this->owner);
        ($this->deleteAsOwner)($browserApp);
        ($this->undeleteAsOwner)($browserApp)->assertSessionHasNoErrors()->assertSessionMissing('developer.credentials.'.$browserApp->id);
        expect($browserApp->fresh()->confidential())->toBeFalse()->and($browserApp->fresh()->revoked)->toBeFalse();
    });

    it('does not lift a suspension', function (): void {
        $this->client->forceFill(['status' => OAuthClientStatus::Suspended])->save();
        ($this->deleteAsOwner)();
        ($this->undeleteAsOwner)()->assertSessionHasNoErrors();
        expect($this->client->fresh()->status)->toBe(OAuthClientStatus::Suspended)->and($this->client->fresh()->usable())->toBeFalse();
    });

    it('sends a machine app back to approval', function (): void {
        $this->client->forceFill(['app_type' => OAuthAppType::Machine, 'grant_types' => ['client_credentials'], 'redirect_uris' => [], 'allowed_scopes' => ['stats:read']])->save();
        ($this->deleteAsOwner)();
        ($this->undeleteAsOwner)()->assertSessionHasNoErrors();
        $secret = $this->post(route('developer.apps.secret.reveal', $this->client))->json('clientSecret');
        expect($this->client->fresh()->status)->toBe(OAuthClientStatus::Testing);
        $this->postJson('/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $this->client->id, 'client_secret' => $secret, 'scope' => 'stats:read'])->assertStatus(400);
    });

    it('drops the first-party mark and keeps the verification and approvals', function (): void {
        $this->client->forceFill(['first_party' => true, 'verified_at' => now()])->save();
        $consent = Consent::create(['user_id' => $this->owner->id, 'client_id' => $this->client->id, 'scopes' => ['openid'], 'granted_at' => now()]);
        ($this->deleteAsOwner)();
        ($this->undeleteAsOwner)()->assertSessionHasNoErrors();
        expect($this->client->fresh()->first_party)->toBeFalse()->and($this->client->fresh()->verified())->toBeTrue()
            ->and($consent->fresh()->revoked_at)->toBeNull()
            ->and(AuditLog::where('event', OAuthAuditEvent::ClientUndeleted)->sole()->details)->toBe(['removed' => ['first-party mark']]);
    });

    it('works until 30 days have passed, for the owner and for administrators', function (): void {
        ($this->deleteAsOwner)();
        $this->travel(30 * 24 * 60 * 60)->seconds();
        ($this->undeleteAsOwner)()->assertForbidden();
        ($this->undeleteAsAdmin)()->assertForbidden();
        $this->travel(-1)->seconds();
        ($this->undeleteAsOwner)()->assertSessionHasNoErrors()->assertRedirect(route('developer.apps.show', $this->client));
    });

    it('is refused at the limit of apps, whoever asks', function (): void {
        config(['oauth.apps_per_person' => 1]);
        ($this->deleteAsOwner)();
        oauthClientFixture($this->owner);
        ($this->undeleteAsOwner)()->assertSessionHasErrors('confirm');
        ($this->undeleteAsAdmin)()->assertSessionHasErrors('confirm');
        expect($this->client->fresh()->revoked)->toBeTrue()->and($this->client->fresh()->acceptsSecret($this->oldSecret))->toBeTrue();
    });

    it('is not possible twice', function (): void {
        ($this->deleteAsOwner)();
        ($this->undeleteAsOwner)()->assertSessionHasNoErrors();
        ($this->undeleteAsOwner)()->assertForbidden();
        ($this->undeleteAsAdmin)()->assertForbidden();
        expect(AuditLog::where('event', OAuthAuditEvent::ClientUndeleted)->count())->toBe(1);
    });
});

describe('who may restore an app', function (): void {
    it('needs the owner, a recent password and a confirmation', function (): void {
        ($this->deleteAsOwner)();
        $address = route('developer.apps.undelete', $this->client);
        auth()->logout();
        $this->flushSession();
        $this->post($address, ['confirm' => true])->assertRedirect('/login');
        $this->actingAs($this->owner)->post($address, ['confirm' => true])->assertRedirect(route('password.confirm'));
        ($this->as)($this->owner)->post($address)->assertRedirect(route('developer.apps.index'))->assertSessionHasErrors('confirm');
        ($this->as)(User::factory()->create(['is_developer' => true]))->post($address, ['confirm' => true])->assertForbidden();
        ($this->as)($this->owner)->post(route('admin.apps.undelete', $this->client), ['confirm' => true])->assertForbidden();
        expect($this->client->fresh()->revoked)->toBeTrue();
    });

    it('leaves an app that an administrator deleted to administrators', function (): void {
        ($this->deleteAsAdmin)();
        ($this->undeleteAsOwner)()->assertForbidden();
        expect($this->client->fresh()->revoked)->toBeTrue()->and($this->client->fresh()->deleted_by)->toBe($this->admin->id);

        ($this->undeleteAsAdmin)()->assertSessionHasNoErrors()->assertRedirect(route('admin.apps.show', $this->client))
            // The secret is the owner's business, so the administrator gets none to see.
            ->assertSessionMissing('developer.credentials.'.$this->client->id);
        expect($this->client->fresh()->revoked)->toBeFalse()->and($this->client->fresh()->acceptsSecret($this->oldSecret))->toBeFalse();
    });

    it('lets an administrator restore what the owner deleted', function (): void {
        ($this->deleteAsOwner)();
        ($this->undeleteAsAdmin)()->assertSessionHasNoErrors();
        expect($this->client->fresh()->revoked)->toBeFalse();
    });

    it('is refused while the account of the owner is being deleted', function (): void {
        ($this->deleteAsOwner)();
        $this->owner->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(30)])->save();
        ($this->undeleteAsAdmin)()->assertForbidden();
        $this->owner->forceFill(['deletion_requested_at' => null, 'deletion_due_at' => null])->save();
        ($this->undeleteAsAdmin)()->assertSessionHasNoErrors();
    });

    it('refuses an app that was deleted before deletions had a date', function (): void {
        $this->client->forceFill(['revoked' => true])->save();
        ($this->undeleteAsOwner)()->assertForbidden();
        ($this->undeleteAsAdmin)()->assertForbidden();
    });

    it('checks again once the app is locked', function (): void {
        ($this->deleteAsOwner)();
        $stale = $this->client->fresh();
        $this->client->newQuery()->whereKey($this->client->id)->update(['deleted_by' => $this->admin->id]);
        $this->actingAs($this->owner);
        expect(fn () => app(UndeleteApplication::class)->handle($stale))->toThrow(AuthorizationException::class);
    });

    it('changes nothing when it cannot be recorded', function (): void {
        ($this->deleteAsOwner)();
        AuditLog::creating(fn (AuditLog $log) => $log->event === OAuthAuditEvent::ClientUndeleted ? throw new RuntimeException('Test audit failure') : null);
        $this->actingAs($this->owner);
        expect(fn () => app(UndeleteApplication::class)->handle($this->client))->toThrow(RuntimeException::class);
        expect($this->client->fresh()->revoked)->toBeTrue()->and($this->client->fresh()->acceptsSecret($this->oldSecret))->toBeTrue();
    });
});

describe('what people see', function (): void {
    it('lists deleted apps with their last day, and only the ones the owner can restore have a button', function (): void {
        $byAdmin = oauthClientFixture($this->owner, true);
        ($this->deleteAsOwner)();
        $this->travel(1)->hours();
        ($this->deleteAsAdmin)($byAdmin);
        oauthClientFixture($this->owner)->forceFill(['revoked' => true, 'deleted_at' => now()->subDays(30)])->save();
        oauthClientFixture(User::factory()->create())->forceFill(['revoked' => true, 'deleted_at' => now()])->save();

        $response = ($this->as)($this->owner)->get(route('developer.apps.index'))->assertInertia(fn (Assert $page) => $page
            ->where('applications.total', 0)->where('deletedApplications.total', 2)
            ->where('deletedApplications.data.0.id', $byAdmin->id)->where('deletedApplications.data.0.canUndelete', false)
            ->where('deletedApplications.data.1.id', $this->client->id)->where('deletedApplications.data.1.canUndelete', true)
            ->where('deletedApplications.data.0.restorable_until', now()->addDays(30)->toIso8601String()));
        assertPageLacks($response, $this->client->fresh()->secret);
    });

    it('keeps both lists on their page', function (): void {
        foreach (range(1, 13) as $number) {
            oauthClientFixture($this->owner)->forceFill(['revoked' => true, 'deleted_at' => now(), 'deleted_by' => $this->owner->id])->save();
        }
        ($this->as)($this->owner)->get(route('developer.apps.index', ['page' => 1, 'deleted' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('applications.data', 1)->has('deletedApplications.data', 1)
            ->where('deletedApplications.prev_page_url', fn (string $address): bool => str_contains($address, 'page=1') && str_contains($address, 'deleted=1')));
    });

    it('offers administrators to delete and restore on the page of the app, with a link to its owner', function (): void {
        ($this->as)($this->admin)->get(route('admin.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page
            ->where('canDelete', true)->where('canUndelete', false)->where('restorableUntil', null)
            ->where('application.owner', ['id' => $this->owner->id, 'name' => $this->owner->name])->missing('application.owner_type'));
        ($this->deleteAsAdmin)();
        $this->get(route('admin.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page
            ->where('application.status', 'Deleted')->where('canDelete', false)->where('canUndelete', true)->where('canRestore', false)
            ->where('restorableUntil', now()->addDays(30)->toIso8601String()));
    });

    it('finds deleted apps by their status', function (): void {
        oauthClientFixture($this->owner);
        ($this->deleteAsOwner)();
        ($this->as)($this->admin)->get(route('admin.apps.index', ['status' => 'deleted']))->assertInertia(fn (Assert $page) => $page
            ->where('applications.total', 1)->where('applications.data.0.id', $this->client->id)->where('applications.data.0.status', 'Deleted'));
    });

    it('tells the owner about every deletion and restore', function (): void {
        ($this->deleteAsOwner)();
        expect(ownerWasTold($this->owner, ApplicationChange::Deleted, 'You can restore it under My apps for 30 days.'))->toBeTrue();
        ($this->undeleteAsOwner)();
        expect(ownerWasTold($this->owner, ApplicationChange::Undeleted, 'If this was not you'))->toBeTrue();
        ($this->deleteAsAdmin)();
        expect(ownerWasTold($this->owner, ApplicationChange::DeletedByAdministrator, 'Only an administrator can restore it'))->toBeTrue();
        ($this->undeleteAsAdmin)();
        expect(ownerWasTold($this->owner, ApplicationChange::UndeletedByAdministrator, 'get a new one on the page of the app'))->toBeTrue();
        Notification::assertSentToTimes($this->owner, ApplicationSecurityChanged::class, 4);
    });

    it('links to the list after a deletion, because the page of the app is closed', function (): void {
        ($this->deleteAsOwner)();
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->toMail($this->owner)->actionUrl === route('developer.apps.index'));
        ($this->undeleteAsOwner)();
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->toMail($this->owner)->actionUrl === route('developer.apps.show', $this->client));
    });
});
