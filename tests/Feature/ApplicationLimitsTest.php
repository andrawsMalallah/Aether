<?php

use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->owner = User::factory()->create(['is_developer' => true]);
    $this->applicationForm = ['app_type' => 'web', 'name' => 'Notes', 'redirect_urls' => 'https://notes.example/callback', 'scopes' => ['openid']];
});

describe('app names', function (): void {
    it('cannot contain the name of Aether', function (string $name, string $type): void {
        $form = $type === 'm2m' ? ['app_type' => 'm2m', 'name' => $name] : [...$this->applicationForm, 'name' => $name];
        $this->actingAs($this->owner)->post(route('developer.apps.store'), $form)->assertSessionHasErrors('name');
        expect(OAuthClient::count())->toBe(0);
    })->with(['Aether Security', 'my AETHER app', 'A e t h e r', 'Ae-ther', 'Aéther', "\u{0410}ether", 'ＡＥＴＨＥＲ'])->with(['web', 'm2m']);

    it('may otherwise be anything', function (string $name): void {
        $this->actingAs($this->owner)->post(route('developer.apps.store'), [...$this->applicationForm, 'name' => $name])->assertSessionHasNoErrors();
    })->with(['Weather', 'Leather shop', 'Ether', 'Заметки', '🎵']);

    it('are checked on edit only when they change', function (): void {
        $client = oauthClientFixture($this->owner, true);
        $client->forceFill(['name' => 'Aether Old'])->save();
        $settings = ['redirect_urls' => 'https://client.example/callback', 'scopes' => ['openid']];
        $this->actingAs($this->owner);
        $this->put(route('developer.apps.update', $client), [...$settings, 'name' => 'Aether Old'])->assertSessionHasNoErrors();
        $this->put(route('developer.apps.update', $client), [...$settings, 'name' => 'Aether New'])->assertSessionHasErrors('name');
        expect($client->fresh()->name)->toBe('Aether Old');
    });
});

describe('the number of apps', function (): void {
    beforeEach(function (): void {
        config(['oauth.apps_per_person' => 2]);
        oauthClientFixture($this->owner, true);
        $this->second = oauthClientFixture($this->owner);
        oauthClientFixture(User::factory()->create());
    });

    it('is ten unless changed', fn () => expect((require config_path('oauth.php'))['apps_per_person'])->toBe(10));

    it('is limited per person, services included', function (array $form): void {
        $this->actingAs($this->owner)->post(route('developer.apps.store'), [...$this->applicationForm, ...$form])->assertSessionHasErrors('name');
        expect(OAuthClient::where('owner_id', $this->owner->id)->count())->toBe(2);
    })->with(['app' => [[]], 'service' => [['app_type' => 'm2m', 'redirect_urls' => null, 'scopes' => null]]]);

    it('is shown before someone fills in the form', function (): void {
        $this->actingAs($this->owner)->get(route('developer.apps.index'))->assertInertia(fn (Assert $page) => $page->where('appLimitReached', 2));
        $this->get(route('developer.apps.create'))->assertInertia(fn (Assert $page) => $page->where('appLimitReached', 2));
        $this->get(route('developer.apps.machine.create'))->assertInertia(fn (Assert $page) => $page->where('appLimitReached', 2));
    });

    it('does not count deleted apps', function (): void {
        $this->second->forceFill(['revoked' => true])->save();
        $this->actingAs($this->owner)->get(route('developer.apps.index'))->assertInertia(fn (Assert $page) => $page->where('appLimitReached', null));
        $this->post(route('developer.apps.store'), $this->applicationForm)->assertSessionHasNoErrors();
    });
});
