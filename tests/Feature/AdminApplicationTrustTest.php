<?php

use App\Actions\Admin\ChangeFirstParty;
use App\Actions\Admin\ChangeMachineApi;
use App\Enums\ApplicationChange;
use App\Enums\OAuthAppType;
use App\Enums\OAuthAuditEvent;
use App\Enums\OAuthClientStatus;
use App\Models\AuditLog;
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
    $this->owner = User::factory()->create(['is_developer' => true]);
    $this->admin = administratorFixture();
    $this->client = oauthClientFixture($this->owner, true);
});

/** Signs in as the administrator, with the password confirmed just now. */
function actAsTrustedAdministrator(object $test): void
{
    $test->actingAs($test->admin)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
}

it('lets only an administrator with a recent password and a confirmation change what an app is trusted with', function (string $routeName): void {
    $address = route($routeName, $this->client);
    $this->post($address, ['confirm' => true])->assertRedirect('/login');
    $this->actingAs($this->owner)->post($address, ['confirm' => true])->assertForbidden();
    $this->actingAs($this->admin)->post($address, ['confirm' => true])->assertRedirect(route('password.confirm'));
    actAsTrustedAdministrator($this);
    $this->post($address)->assertRedirect(route('admin.apps.show', $this->client))->assertSessionHasErrors('confirm');

    expect($this->client->fresh()->introspection_client_ids)->toBeNull()->and($this->client->fresh()->first_party)->toBeFalse()
        ->and(AuditLog::count())->toBe(0);
})->with(['admin.apps.api.turn-on', 'admin.apps.api.turn-off', 'admin.apps.first-party.add', 'admin.apps.first-party.remove']);

describe('the API switch', function (): void {
    it('lets a machine app be approved for an API that was turned on, and call it', function (): void {
        $machine = oauthClientFixture($this->owner, true);
        $machine->forceFill(['app_type' => OAuthAppType::Machine, 'status' => OAuthClientStatus::Testing, 'grant_types' => ['client_credentials'], 'redirect_uris' => [], 'allowed_scopes' => []])->save();
        actAsTrustedAdministrator($this);
        $this->get(route('admin.apps.machine.approve.confirm', $machine))->assertInertia(fn (Assert $page) => $page->where('resources.total', 0));

        $this->post(route('admin.apps.api.turn-on', $this->client), ['confirm' => true])->assertRedirect(route('admin.apps.show', $this->client));

        expect($this->client->fresh()->introspection_client_ids)->toBe([]);
        $this->get(route('admin.apps.machine.approve.confirm', $machine))->assertInertia(fn (Assert $page) => $page->where('resources.data.0.id', $this->client->id));
        $this->post(route('admin.apps.machine.approve', $machine), ['scopes' => ['stats:read'], 'resources' => [$this->client->id], 'confirm' => true])->assertRedirect(route('admin.apps.show', $machine));
        $token = $this->postJson('/oauth/token', ['client_id' => $machine->id, 'client_secret' => $machine->plainSecret, 'grant_type' => 'client_credentials', 'scope' => 'stats:read'])->assertOk()->json('access_token');
        $introspection = ['client_id' => $this->client->id, 'client_secret' => $this->client->plainSecret, 'token' => $token];
        $this->postJson('/oauth/introspect', $introspection)->assertOk()->assertJsonPath('active', true)->assertJsonPath('scope', 'stats:read');

        $this->get(route('admin.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('servicesUsingApi', 1));
        $this->post(route('admin.apps.api.turn-off', $this->client), ['confirm' => true])->assertRedirect(route('admin.apps.show', $this->client));
        expect($this->client->fresh()->introspection_client_ids)->toBeNull();
        $this->postJson('/oauth/introspect', $introspection)->assertOk()->assertExactJson(['active' => false]);
    });

    it('keeps the services that already use an API when it is turned on a second time', function (): void {
        $this->client->forceFill(['introspection_client_ids' => ['existing-service']])->save();
        actAsTrustedAdministrator($this);
        $this->post(route('admin.apps.api.turn-on', $this->client), ['confirm' => true])->assertForbidden();
        expect($this->client->fresh()->introspection_client_ids)->toBe(['existing-service']);
    });

    it('does not count deleted services', function (): void {
        $deleted = oauthClientFixture($this->owner, true);
        $deleted->forceFill(['revoked' => true])->save();
        $this->client->forceFill(['introspection_client_ids' => [$deleted->id]])->save();
        actAsTrustedAdministrator($this);
        $this->get(route('admin.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('servicesUsingApi', 0)->where('application.api', true)
            ->where('canTurnOnApi', false)->where('canTurnOffApi', true));
    });

    it('is only for working web apps with a secret', function (array $changes): void {
        $this->client->forceFill($changes)->save();
        actAsTrustedAdministrator($this);
        $this->get(route('admin.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('canTurnOnApi', false));
        $this->post(route('admin.apps.api.turn-on', $this->client), ['confirm' => true])->assertForbidden();
        expect($this->client->fresh()->introspection_client_ids)->toBeNull()->and(AuditLog::count())->toBe(0);
    })->with([
        'browser app' => [['app_type' => OAuthAppType::Spa, 'secret' => null]],
        'machine app' => [['app_type' => OAuthAppType::Machine]],
        'no secret' => [['secret' => null]],
        'suspended' => [['status' => OAuthClientStatus::Suspended]],
        'deleted' => [['revoked' => true]],
    ]);

    it('records both changes in the audit log', function (): void {
        $this->actingAs($this->admin);
        app(ChangeMachineApi::class)->handle($this->client, true);
        app(ChangeMachineApi::class)->handle($this->client, false);
        $entries = AuditLog::orderBy('id')->get();
        expect($entries->pluck('event')->all())->toBe([OAuthAuditEvent::MachineApiTurnedOn, OAuthAuditEvent::MachineApiTurnedOff])
            ->and($entries->pluck('user_id')->unique()->all())->toBe([$this->admin->id])
            ->and($entries->pluck('client_id')->unique()->all())->toBe([$this->client->id]);
    });
});

describe('the first-party mark', function (): void {
    it('skips the consent screen while the app has it, and tells the owner', function (): void {
        $person = User::factory()->create();
        $signIn = oauthAuthorizeUrl(oauthParameters($this->client));
        $this->actingAs($person)->get($signIn)->assertOk();

        actAsTrustedAdministrator($this);
        $this->post(route('admin.apps.first-party.add', $this->client), ['confirm' => true])->assertRedirect(route('admin.apps.show', $this->client));
        $this->actingAs($person)->get($signIn)->assertRedirectContains('https://client.example/callback');
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, function (ApplicationSecurityChanged $notice): bool {
            $text = (string) $notice->toMail($this->owner)->render();

            // An administrator did it, so "If this was not you" would only alarm the owner.
            return $notice->change === ApplicationChange::FirstPartyAdded && ! str_contains($text, 'If this was');
        });

        actAsTrustedAdministrator($this);
        $this->post(route('admin.apps.first-party.remove', $this->client), ['confirm' => true])->assertRedirect(route('admin.apps.show', $this->client));
        $this->actingAs($person)->get($signIn)->assertOk();
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === ApplicationChange::FirstPartyRemoved);
        expect(AuditLog::whereIn('event', [OAuthAuditEvent::FirstPartyAdded, OAuthAuditEvent::FirstPartyRemoved])->where('user_id', $this->admin->id)->where('client_id', $this->client->id)->count())->toBe(2);
    });

    it('is possible for every kind of app that signs people in', function (OAuthAppType $type, bool $confidential): void {
        $client = oauthClientFixture($this->owner, $confidential);
        $client->forceFill(['app_type' => $type])->save();
        $this->actingAs($this->admin);
        app(ChangeFirstParty::class)->handle($client, true);
        expect($client->fresh()->first_party)->toBeTrue();
    })->with([[OAuthAppType::Web, true], [OAuthAppType::Spa, false], [OAuthAppType::Mobile, false]]);

    it('is refused for apps it does not fit', function (array $changes): void {
        $this->client->forceFill($changes)->save();
        actAsTrustedAdministrator($this);
        $this->get(route('admin.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('canAddFirstParty', false));
        $this->post(route('admin.apps.first-party.add', $this->client), ['confirm' => true])->assertForbidden();
        expect($this->client->fresh()->first_party)->toBeFalse()->and(AuditLog::count())->toBe(0);
        Notification::assertNothingSent();
    })->with([
        'testing' => [['status' => OAuthClientStatus::Testing]],
        'suspended' => [['status' => OAuthClientStatus::Suspended]],
        'deleted' => [['revoked' => true]],
        'machine' => [['app_type' => OAuthAppType::Machine]],
        'no return address' => [['redirect_uris' => []]],
        'a local return address' => [['redirect_uris' => ['https://client.example/callback', 'http://localhost:3000/callback']]],
    ]);

    it('checks the current app, not an older copy of it', function (): void {
        $this->actingAs($this->admin);
        OAuthClient::query()->whereKey($this->client->id)->update(['status' => OAuthClientStatus::Suspended]);
        expect(fn () => app(ChangeFirstParty::class)->handle($this->client, true))->toThrow(AuthorizationException::class)
            ->and($this->client->fresh()->first_party)->toBeFalse();
    });

    it('ends when the app is suspended, so going Live again does not bring it back', function (): void {
        $this->client->forceFill(['first_party' => true])->save();
        actAsTrustedAdministrator($this);
        $this->post(route('admin.apps.suspend', $this->client), ['confirm' => true]);
        expect($this->client->fresh()->first_party)->toBeFalse();
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === ApplicationChange::FirstPartySuspended);
        expect(AuditLog::where('event', OAuthAuditEvent::ClientSuspended)->sole()->details)->toBe(['removed' => ['first-party mark']]);
    });

    it('is not mentioned when a suspended app never had it', function (): void {
        actAsTrustedAdministrator($this);
        $this->post(route('admin.apps.suspend', $this->client), ['confirm' => true]);
        Notification::assertSentToTimes($this->owner, ApplicationSecurityChanged::class, 1);
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === ApplicationChange::Suspended);
        expect(AuditLog::where('event', OAuthAuditEvent::ClientSuspended)->sole()->details)->toBeNull();
    });

    describe('when the owner edits the app', function (): void {
        beforeEach(function (): void {
            $this->client->forceFill(['first_party' => true, 'allowed_scopes' => ['openid', 'email']])->save();
            $this->settings = ['name' => $this->client->name, 'redirect_urls' => 'https://client.example/callback', 'scopes' => ['openid', 'email']];
            $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        });

        it('ends with a new return address or an added permission', function (array $changes): void {
            $this->put(route('developer.apps.update', $this->client), [...$this->settings, ...$changes])->assertSessionHasNoErrors();
            expect($this->client->fresh()->first_party)->toBeFalse();
            Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === ApplicationChange::FirstPartyLost);
            expect(AuditLog::where('event', OAuthAuditEvent::ClientUpdated)->sole()->details['changed'])->toContain('first-party mark');
            $this->actingAs(User::factory()->create())->get(oauthAuthorizeUrl(oauthParameters($this->client->fresh())))->assertOk();
        })->with([
            'another address' => [['redirect_urls' => 'https://other.example/callback']],
            'one address more' => [['redirect_urls' => "https://client.example/callback\nhttps://other.example/callback"]],
            'one permission more' => [['scopes' => ['openid', 'email', 'profile']]],
        ]);

        it('stays with other changes', function (array $changes): void {
            $this->put(route('developer.apps.update', $this->client), [...$this->settings, ...$changes])->assertSessionHasNoErrors();
            expect($this->client->fresh()->first_party)->toBeTrue();
            Notification::assertNothingSent();
        })->with([
            'name' => [['name' => 'Renamed']],
            'one permission less' => [['scopes' => ['openid']]],
            'permissions in another order' => [['scopes' => ['email', 'openid']]],
        ]);

        it('says so on the edit page', function (): void {
            $this->get(route('developer.apps.edit', $this->client))->assertInertia(fn (Assert $page) => $page->where('application.first_party', true));
        });
    });
});
