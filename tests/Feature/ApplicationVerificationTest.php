<?php

use App\Enums\ApplicationChange;
use App\Enums\OAuthAppType;
use App\Enums\OAuthAuditEvent;
use App\Enums\OAuthClientStatus;
use App\Http\Resources\AccountExportConsentResource;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\ApplicationApproved;
use App\Notifications\ApplicationSecurityChanged;
use App\Services\PrivateStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    Storage::fake(PrivateStorage::name());
    $this->owner = User::factory()->create(['is_developer' => true]);
    $this->admin = administratorFixture();
    $this->person = User::factory()->create();
    $this->client = oauthClientFixture($this->owner, true);
    $this->client->forceFill(['name' => 'Aether Security', 'logo_path' => UploadedFile::fake()->image('logo.png')->store('oauth-client-logos', PrivateStorage::name())])->save();
});

function verifiedApp(OAuthClient $client): OAuthClient
{
    $client->forceFill(['verified_at' => now()])->save();

    return $client;
}

function actAsVerifyingAdministrator(object $test): void
{
    $test->actingAs($test->admin)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
}

describe('what people see', function (): void {
    it('is the web address on the Allow page until the app is checked', function (): void {
        $this->actingAs($this->person);
        $allowPage = $this->get(oauthAuthorizeUrl(oauthParameters($this->client)))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('application', ['name' => 'client.example', 'logo_url' => null, 'address' => 'client.example', 'verified' => false, 'privacy_url' => null]));
        assertPageLacks($allowPage, 'Aether Security');

        verifiedApp($this->client);
        $this->get(oauthAuthorizeUrl(oauthParameters($this->client)))
            ->assertInertia(fn (Assert $page) => $page->where('application.name', 'Aether Security')->where('application.address', 'client.example')
                ->where('application.verified', true)->where('application.logo_url', fn (?string $address): bool => $address !== null));
    });

    it('is the address of this sign-in when an app has several', function (): void {
        $this->client->forceFill(['redirect_uris' => ['https://first.example/callback', 'https://Second.example:8443/callback']])->save();
        $this->actingAs($this->person)->get(oauthAuthorizeUrl([...oauthParameters($this->client), 'redirect_uri' => 'https://Second.example:8443/callback']))
            ->assertInertia(fn (Assert $page) => $page->where('application.address', 'second.example:8443'));
    });

    it('is the web address in Connected apps, the approval email and the data export', function (bool $verified, string $shown): void {
        if ($verified) {
            verifiedApp($this->client);
        }
        oauthCode($this, $this->person, $this->client);

        $this->get(route('account.connected-apps.index'))->assertInertia(fn (Assert $page) => $page->where('applications.data.0.name', $shown));
        Notification::assertSentTo($this->person, ApplicationApproved::class, fn (ApplicationApproved $notice): bool => $notice->applicationName === $shown);
        expect((new AccountExportConsentResource(Consent::with('client')->sole()))->resolve()['application_name'])->toBe($shown);
    })->with([[false, 'client.example'], [true, 'Aether Security']]);

    it('does not include the logo of an app nobody checked', function (): void {
        $logo = route('passport.client.logo', $this->client);
        $this->actingAs($this->person)->get($logo)->assertForbidden();
        $this->actingAs($this->owner)->get($logo)->assertOk();
        $this->actingAs($this->admin)->get($logo)->assertOk();
        verifiedApp($this->client);
        $this->actingAs($this->person)->get($logo)->assertOk();
    });
});

describe('verifying', function (): void {
    beforeEach(function (): void {
        $this->verify = fn (array $data = []) => $this->post(route('admin.apps.verify', $this->client), ['confirm' => true, 'seen' => $this->client->fresh()->publicDetailsHash(), ...$data]);
    });

    it('is only for an administrator with a recent password and a confirmation', function (string $routeName): void {
        $address = route($routeName, $this->client);
        $this->post($address, ['confirm' => true])->assertRedirect('/login');
        $this->actingAs($this->owner)->post($address, ['confirm' => true])->assertForbidden();
        $this->actingAs($this->admin)->post($address, ['confirm' => true])->assertRedirect(route('password.confirm'));
        actAsVerifyingAdministrator($this);
        $this->post($address)->assertSessionHasErrors('confirm');
        expect(AuditLog::count())->toBe(0);
    })->with(['admin.apps.verify', 'admin.apps.verification.remove']);

    it('shows the name and logo, tells the owner and is recorded, both ways', function (): void {
        actAsVerifyingAdministrator($this);
        ($this->verify)()->assertRedirect(route('admin.apps.show', $this->client));
        expect($this->client->fresh()->verified())->toBeTrue();
        $this->post(route('admin.apps.verification.remove', $this->client), ['confirm' => true])->assertRedirect(route('admin.apps.show', $this->client));
        expect($this->client->fresh()->verified())->toBeFalse()
            ->and(AuditLog::orderBy('id')->pluck('event')->all())->toBe([OAuthAuditEvent::ClientVerified, OAuthAuditEvent::ClientVerificationRemoved]);
        foreach ([ApplicationChange::Verified, ApplicationChange::VerificationRemoved] as $change) {
            Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === $change);
        }
    });

    it('is refused when the app changed after the administrator looked at it', function (array $changes): void {
        actAsVerifyingAdministrator($this);
        $seen = null;
        $this->get(route('admin.apps.show', $this->client))->assertInertia(function (Assert $page) use (&$seen): void {
            $page->where('canVerify', true)->where('publicDetailsHash', function (string $hash) use (&$seen): bool {
                $seen = $hash;

                return true;
            });
        });
        $this->client->forceFill($changes)->save();
        ($this->verify)(['seen' => $seen])->assertSessionHasErrors('confirm');
        expect($this->client->fresh()->verified())->toBeFalse();
    })->with([
        'name' => [['name' => 'Something else']],
        'logo' => [['logo_path' => 'oauth-client-logos/other.png']],
        'return address' => [['redirect_uris' => ['https://other.example/callback']]],
        'privacy link' => [['privacy_url' => 'https://other.example/privacy']],
    ]);

    it('does not fit every app', function (array $changes): void {
        $this->client->forceFill($changes)->save();
        actAsVerifyingAdministrator($this);
        $this->get(route('admin.apps.show', $this->client))->assertInertia(fn (Assert $page) => $page->where('canVerify', false));
        ($this->verify)()->assertForbidden();
    })->with([
        'machine' => [['app_type' => OAuthAppType::Machine, 'redirect_uris' => []]],
        'suspended' => [['status' => OAuthClientStatus::Suspended]],
        'deleted' => [['revoked' => true]],
        'already verified' => [['verified_at' => '2026-12-31 10:00:00']],
    ]);

    it('has a filter that finds the apps still to check', function (): void {
        $checked = verifiedApp(oauthClientFixture($this->owner));
        $deleted = oauthClientFixture($this->owner);
        $deleted->forceFill(['revoked' => true])->save();
        $machine = oauthClientFixture($this->owner, true);
        $machine->forceFill(['app_type' => OAuthAppType::Machine])->save();
        $this->actingAs($this->admin);
        $this->get('/admin/apps?verification=unverified')->assertInertia(fn (Assert $page) => $page->where('applications.total', 1)->where('applications.data.0.id', $this->client->id));
        $this->get('/admin/apps?verification=verified')->assertInertia(fn (Assert $page) => $page->where('applications.total', 1)->where('applications.data.0.id', $checked->id));
        $this->get('/admin/apps?verification=other')->assertSessionHasErrors('verification');
    });
});

describe('when the owner edits a verified app', function (): void {
    beforeEach(function (): void {
        verifiedApp($this->client)->forceFill(['name' => 'Notes'])->save();
        $this->settings = ['name' => 'Notes', 'redirect_urls' => 'https://client.example/callback', 'scopes' => ['openid', 'profile', 'email']];
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    });

    it('it has to be checked again after a new name, logo, privacy link or return address', function (Closure $changes): void {
        $this->put(route('developer.apps.update', $this->client), [...$this->settings, ...$changes()])->assertSessionHasNoErrors();
        expect($this->client->fresh()->verified())->toBeFalse();
        Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change === ApplicationChange::VerificationLost);
        expect(AuditLog::where('event', OAuthAuditEvent::ClientUpdated)->sole()->details['changed'])->toContain('verification');
    })->with([
        'name' => [fn (): array => ['name' => 'Bank']],
        'logo' => [fn (): array => ['logo' => UploadedFile::fake()->image('new.png')]],
        'return address' => [fn (): array => ['redirect_urls' => 'https://other.example/callback']],
        'privacy link' => [fn (): array => ['privacy_url' => 'https://client.example/privacy']],
    ]);

    it('it stays verified after other changes', function (array $changes): void {
        $this->put(route('developer.apps.update', $this->client), [...$this->settings, ...$changes])->assertSessionHasNoErrors();
        expect($this->client->fresh()->verified())->toBeTrue();
        Notification::assertNothingSent();
    })->with(['homepage' => [['homepage_url' => 'https://client.example']], 'permission' => [['scopes' => ['openid']]]]);

    it('cannot verify itself through the settings form', function (): void {
        $this->client->forceFill(['verified_at' => null])->save();
        $this->put(route('developer.apps.update', $this->client), [...$this->settings, 'verified_at' => now()->toDateTimeString()]);
        expect($this->client->fresh()->verified())->toBeFalse();
    });
});

describe('privacy policy link', function (): void {
    it('is on the Allow page of a checked app only', function (bool $verified, ?string $shown): void {
        $this->client->forceFill(['privacy_url' => 'https://client.example/privacy'])->save();
        if ($verified) {
            verifiedApp($this->client);
        }

        $this->actingAs($this->person)->get(oauthAuthorizeUrl(oauthParameters($this->client)))
            ->assertInertia(fn (Assert $page) => $page->where('application.privacy_url', $shown));
    })->with(['checked' => [true, 'https://client.example/privacy'], 'not checked' => [false, null]]);

    it('is saved with a new app, and must start with https', function (): void {
        $this->actingAs($this->owner);
        $form = ['app_type' => 'web', 'name' => 'Notes', 'redirect_urls' => 'https://notes.example/callback', 'scopes' => ['openid']];

        $this->post(route('developer.apps.store'), [...$form, 'privacy_url' => 'http://notes.example/privacy'])->assertSessionHasErrors('privacy_url');
        $this->post(route('developer.apps.store'), [...$form, 'privacy_url' => 'https://notes.example/privacy'])->assertSessionHasNoErrors();

        $client = OAuthClient::where('name', 'Notes')->sole();
        expect($client->privacy_url)->toBe('https://notes.example/privacy');
        $this->get(route('developer.apps.show', $client))
            ->assertInertia(fn (Assert $page) => $page->where('application.privacy_url', 'https://notes.example/privacy'));
    });
});

it('tells the owner on the app page whether it is checked and what people see', function (): void {
    $this->actingAs($this->owner)->get(route('developer.apps.show', $this->client))
        ->assertInertia(fn (Assert $page) => $page->where('application.verified', false)->where('application.address', 'client.example'));
});
