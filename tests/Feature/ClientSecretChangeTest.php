<?php

use App\Enums\OAuthAppType;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->freezeSecond();
    $this->owner = User::factory()->create(['is_developer' => true]);
    $this->client = oauthClientFixture($this->owner, true);
    $this->client->forceFill(['app_type' => OAuthAppType::Machine, 'grant_types' => ['client_credentials'], 'redirect_uris' => [], 'allowed_scopes' => ['stats:read']])->save();
    $this->oldSecret = $this->client->plainSecret;
    $this->requestToken = fn (string $secret) => $this->postJson('/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $this->client->id, 'client_secret' => $secret, 'scope' => 'stats:read']);
    $this->changeSecret = function (array $data = []): string {
        $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->post(route('developer.apps.secret.store', $this->client), ['confirm' => true, ...$data])->assertSessionHasNoErrors()->assertRedirect(route('developer.apps.show', $this->client));

        return $this->post(route('developer.apps.secret.reveal', $this->client))->json('clientSecret');
    };
});

it('keeps the old secret and the tokens working for 24 hours', function (): void {
    $token = ($this->requestToken)($this->oldSecret)->assertOk()->json('access_token');
    $newSecret = ($this->changeSecret)();

    expect($newSecret)->not->toBe($this->oldSecret)->and(oauthBearerWorks($token))->toBeTrue();
    ($this->requestToken)($newSecret)->assertOk();
    $this->travel(24 * 60 * 60 - 1)->seconds();
    ($this->requestToken)($this->oldSecret)->assertOk();
    $this->travel(1)->seconds();
    ($this->requestToken)($this->oldSecret)->assertUnauthorized();
    ($this->requestToken)($newSecret)->assertOk();
});

it('stops the old secret and the tokens at once when someone else may know it', function (): void {
    $token = ($this->requestToken)($this->oldSecret)->json('access_token');
    $newSecret = ($this->changeSecret)(['leaked' => true]);

    ($this->requestToken)($this->oldSecret)->assertUnauthorized();
    ($this->requestToken)($newSecret)->assertOk();
    expect(oauthBearerWorks($token))->toBeFalse();
});

it('also stops an even older secret that was still allowed', function (): void {
    ($this->changeSecret)();
    ($this->changeSecret)(['leaked' => true]);
    ($this->requestToken)($this->oldSecret)->assertUnauthorized();
});

it('allows only the last two secrets', function (): void {
    $second = ($this->changeSecret)();
    $third = ($this->changeSecret)();
    ($this->requestToken)($this->oldSecret)->assertUnauthorized();
    ($this->requestToken)($second)->assertOk();
    ($this->requestToken)($third)->assertOk();
});

it('lets the old secret check and revoke tokens too', function (): void {
    $token = ($this->requestToken)($this->oldSecret)->json('access_token');
    $api = oauthClientFixture($this->owner, true);
    $api->forceFill(['introspection_client_ids' => [$this->client->id]])->save();
    $oldApiSecret = $api->plainSecret;
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])->post(route('developer.apps.secret.store', $api), ['confirm' => true]);
    ($this->changeSecret)();
    $inspect = fn () => $this->postJson('/oauth/introspect', ['client_id' => $api->id, 'client_secret' => $oldApiSecret, 'token' => $token]);

    $inspect()->assertOk()->assertJsonPath('active', true);
    $this->postJson('/oauth/revoke', ['client_id' => $this->client->id, 'client_secret' => $this->oldSecret, 'token' => $token])->assertOk();
    $inspect()->assertOk()->assertJsonPath('active', false);
    $this->travel(1)->days();
    $inspect()->assertUnauthorized();
    $this->postJson('/oauth/revoke', ['client_id' => $this->client->id, 'client_secret' => $this->oldSecret, 'token' => $token])->assertUnauthorized();
});

it('tells the owner which of the two happened and never exposes a secret', function (bool $leaked, string $change, string $words): void {
    $newSecret = ($this->changeSecret)(['leaked' => $leaked]);

    Notification::assertSentTo($this->owner, ApplicationSecurityChanged::class, fn (ApplicationSecurityChanged $notice): bool => $notice->change->value === $change
        && str_contains((string) $notice->toMail($this->owner)->render(), $words));
    $entry = json_encode(AuditLog::where('event', OAuthAuditEvent::ClientSecretRegenerated)->sole());
    expect($entry)->not->toContain($newSecret)->not->toContain($this->oldSecret)
        ->and(json_encode($this->client->fresh()))->not->toContain('previous_secret":');
    $page = $this->get(route('developer.apps.show', $this->client))
        ->assertInertia(fn (Assert $page) => $page->where('oldSecretWorksUntil', $leaked ? null : now()->addDay()->toIso8601String()));
    assertPageLacks($page, $newSecret, $this->oldSecret, $this->client->fresh()->secret);
})->with([
    [false, 'secret_replaced', '24 hours'],
    [true, 'secret_stopped', 'stopped working at once'],
]);

it('refuses anything but yes or no for a leaked secret', function (): void {
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('developer.apps.secret.store', $this->client), ['confirm' => true, 'leaked' => 'maybe'])->assertSessionHasErrors('leaked');
    ($this->requestToken)($this->oldSecret)->assertOk();
});
