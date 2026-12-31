<?php

use App\Actions\Admin\RestoreApplication;
use App\Actions\Admin\SuspendApplication;
use App\Enums\ApplicationChange;
use App\Enums\OAuthAppType;
use App\Enums\OAuthAuditEvent;
use App\Enums\OAuthClientStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use App\Services\OAuth\RevokeCredentials;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('combines application name or exact id search with status and type and distinguishes revoked clients', function (): void {
    $owner = User::factory()->create();
    $live = oauthClientFixture($owner, true);
    $live->forceFill(['name' => 'Matching web'])->save();
    $revoked = oauthClientFixture($owner, true);
    $revoked->forceFill(['name' => 'Matching revoked', 'revoked' => true])->save();
    $spa = oauthClientFixture($owner);
    $spa->forceFill(['name' => 'Matching SPA'])->save();
    $suspended = oauthClientFixture($owner, true);
    $suspended->forceFill(['name' => 'Matching suspended', 'status' => OAuthClientStatus::Suspended])->save();
    $this->actingAs(administratorFixture());
    foreach ([
        ['search' => 'matching', 'status' => 'live', 'type' => 'web', 'expected' => $live->id],
        ['search' => $spa->id, 'type' => 'spa', 'expected' => $spa->id],
        ['status' => 'deleted', 'expected' => $revoked->id],
        ['search' => 'Matching', 'status' => 'suspended', 'type' => 'web', 'expected' => $suspended->id],
    ] as $case) {
        $expected = $case['expected'];
        unset($case['expected']);
        $this->get('/admin/apps?'.http_build_query($case))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/apps/Index')
                ->where('applications.total', 1)->where('applications.data.0.id', $expected))
            ->assertHeader('Cache-Control', 'no-store, private');
    }
    $this->get('/admin/apps?search='.$spa->id.'&type=web')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('applications.data', 0)->where('filters.type', 'web'));
});

it('treats search wildcard characters and injection as literal data and escapes reflected text', function (): void {
    $client = oauthClientFixture(User::factory()->create(), true);
    $client->forceFill(['name' => 'Literal 100%_! marker'])->save();
    oauthClientFixture(User::factory()->create(), true);
    $this->actingAs(administratorFixture())->get('/admin/apps?'.http_build_query(['search' => '%_!']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('applications.total', 1));
    $this->get('/admin/apps?'.http_build_query(['search' => "' OR 1=1 --"]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('applications.data', 0));
    $this->get('/admin/apps?'.http_build_query(['search' => '<script>alert(1)</script>']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.search', '<script>alert(1)</script>'))
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('preserves only validated filters across pages and applying filters resets the page', function (): void {
    $owner = User::factory()->create();
    for ($number = 0; $number < 16; $number++) {
        $client = oauthClientFixture($owner, true);
        $client->forceFill(['name' => 'Page fixture '.$number])->save();
    }
    $response = $this->actingAs(administratorFixture())->get('/admin/apps?search=Page&status=live&type=web&unrelated=discard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('applications.total', 16)->has('applications.data', 15));
    parse_str(parse_url(inertiaProps($response)['applications']['next_page_url'], PHP_URL_QUERY), $query);
    expect($query)->toBe(['search' => 'Page', 'status' => 'live', 'type' => 'web', 'page' => '2']);
    $this->get('/admin/apps?search=Page&status=live&type=web&page=2')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('applications.data', 1)
            ->where('filters', ['search' => 'Page', 'status' => 'live', 'type' => 'web']));
    $this->get('/admin/apps')->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters', []));
});

it('rejects malformed application filters without flashing array input or redirect loops', function (array $filters, string $field): void {
    $this->actingAs(administratorFixture())->get('/admin/apps?'.http_build_query($filters))
        ->assertRedirect(route('admin.apps.index'));
    $page = $this->get('/admin/apps')->assertOk();
    expect(inertiaPage($page)['component'])->toBe('admin/apps/Index')->and(inertiaProps($page)['errors'])->toHaveKey($field);
})->with([
    'search array' => [['search' => ['bad']], 'search'],
    'long search' => [['search' => str_repeat('x', 256)], 'search'],
    'status array' => [['status' => ['live']], 'status'],
    'unknown status' => [['status' => 'unknown'], 'status'],
    'type array' => [['type' => ['web']], 'type'],
    'unknown type' => [['type' => 'desktop'], 'type'],
    'page array' => [['page' => [2]], 'page'],
    'negative page' => [['page' => -1], 'page'],
]);

it('warns about ownerless restoration and never silently assigns ownership or enables sign in', function (): void {
    $client = oauthClientFixture(confidential: true);
    $client->forceFill(['status' => OAuthClientStatus::Suspended])->save();
    $admin = administratorFixture();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->get(route('admin.apps.show', $client))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/apps/Show')
            ->where('application.owner', null)->where('application.machine', false)->where('canRestore', true)->where('canSuspend', false));
    $this->post(route('admin.apps.restore', $client), ['confirm' => true])->assertRedirect();
    expect($client->fresh()->owner_id)->toBeNull()->and($client->fresh()->status)->toBe(OAuthClientStatus::Testing)
        ->and($client->fresh()->acceptsUser($admin))->toBeFalse();
});

it('restores to owner only testing without reviving credentials and allows explicit owner publication', function (): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($owner, true);
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $owner, $client)))->assertOk()->json();
    $pending = oauthCode($this, $owner, $client);
    $admin = administratorFixture();
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('admin.apps.suspend', $client), ['confirm' => true])->assertRedirect();
    $original = $client->fresh()->getRawOriginal();
    $this->post(route('admin.apps.restore', $client), ['confirm' => true, 'status' => 'live', 'revoked' => false, 'secret' => 'injected'])
        ->assertRedirect(route('admin.apps.show', $client))->assertHeader('Cache-Control', 'no-store, private');
    $restored = $client->fresh();
    expect($restored->status)->toBe(OAuthClientStatus::Testing)->and($restored->secret)->toBe($original['secret'])
        ->and($restored->owner_id)->toBe($owner->id)->and($restored->grant_types)->toBe($client->grant_types)
        ->and(oauthBearerWorks($tokens['access_token']))->toBeFalse();
    $audit = AuditLog::where('event', OAuthAuditEvent::ClientRestored)->sole();
    expect($audit->user_id)->toBe($admin->id)->and($audit->client_id)->toBe($client->id);
    $this->post(route('admin.apps.restore', $client), ['confirm' => true])->assertForbidden();
    $this->actingAs(User::factory()->create())->get(oauthAuthorizeUrl(oauthParameters($client)))->assertForbidden();
    $freshCode = oauthCode($this, $owner, $client);
    $this->postJson('/oauth/token', oauthExchange($client, $freshCode))->assertOk();
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('developer.apps.publish.store', $client), ['confirm' => true])->assertRedirect();
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Live);
    $this->postJson('/oauth/token', oauthExchange($client, $pending))->assertStatus(400);
    $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'client_secret' => $client->plainSecret, 'refresh_token' => $tokens['refresh_token']])->assertStatus(400);
    expect(oauthBearerWorks($tokens['access_token']))->toBeFalse();
});

it('emails the owner when an app is suspended and when it is restored', function (OAuthAppType $type): void {
    Notification::fake();
    $owner = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($owner, in_array($type, [OAuthAppType::Web, OAuthAppType::Machine], true));
    $client->forceFill(['name' => '[free](https://evil.example)', 'app_type' => $type])->save();
    $this->actingAs(administratorFixture())->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    foreach (['suspend' => ApplicationChange::Suspended, 'restore' => ApplicationChange::Restored] as $action => $change) {
        $this->post(route('admin.apps.'.$action, $client), ['confirm' => true])->assertRedirect();
        Notification::assertSentTo($owner, ApplicationSecurityChanged::class, function (ApplicationSecurityChanged $notice) use ($change, $client, $owner): bool {
            if ($notice->change !== $change) {
                return false;
            }
            $mail = $notice->toMail($owner);
            // An administrator did it, so the mail must not tell the owner to reset their password.
            expect($mail->actionUrl)->toBe(route('developer.apps.show', $client))
                ->and((string) $mail->render())->toContain('An administrator '.$change->value.' your app')->not->toContain('reset your Aether password')
                ->not->toContain('href="https://evil.example');

            return true;
        });
    }
    Notification::assertSentToTimes($owner, ApplicationSecurityChanged::class, 2);
})->with(OAuthAppType::cases());

it('sends no email when suspending or restoring an app fails', function (string $action, OAuthClientStatus $status): void {
    Notification::fake();
    $client = oauthClientFixture(User::factory()->create(), true);
    $client->forceFill(['status' => $status])->save();
    $this->actingAs(administratorFixture());
    $this->mock(RevokeCredentials::class)->shouldReceive('forClient')->andThrow(new RuntimeException('Cleanup failed.'));
    expect(fn () => app($action)->handle($client))->toThrow(RuntimeException::class);
    Notification::assertNothingSent();
})->with([[SuspendApplication::class, OAuthClientStatus::Live], [RestoreApplication::class, OAuthClientStatus::Suspended]]);

it('protects restoration with verified admin two factor recent password and explicit confirmation', function (): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($owner, true);
    $client->forceFill(['status' => OAuthClientStatus::Suspended])->save();
    $url = route('admin.apps.restore', $client);
    $this->post($url, ['confirm' => true])->assertRedirect('/login');
    $this->actingAs($owner)->post($url, ['confirm' => true])->assertForbidden();
    $admin = administratorFixture();
    $admin->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($admin)->post($url, ['confirm' => true])->assertRedirect('/email/verify');
    $admin->forceFill(['email_verified_at' => now(), 'two_factor_confirmed_at' => null])->save();
    $this->actingAs($admin)->post($url, ['confirm' => true])->assertRedirect(route('account.security'));
    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($admin)->post($url, ['confirm' => true])->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => now()->subSeconds(1801)->timestamp])->post($url, ['confirm' => true])->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->post($url)->assertSessionHasErrors('confirm');
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Suspended);
});

it('refuses restoration of available or revoked applications', function (string $state): void {
    $client = oauthClientFixture(User::factory()->create(), true);
    $client->forceFill(['status' => $state === 'revoked' ? OAuthClientStatus::Suspended : OAuthClientStatus::from($state), 'revoked' => $state === 'revoked'])->save();
    $this->actingAs(administratorFixture())->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('admin.apps.restore', $client), ['confirm' => true])->assertForbidden();
    expect(AuditLog::count())->toBe(0);
})->with(['live', 'testing', 'revoked']);

it('rechecks locked restoration state and rolls back if credential cleanup fails', function (): void {
    $client = oauthClientFixture(User::factory()->create(), true);
    $client->forceFill(['status' => OAuthClientStatus::Suspended])->save();
    $this->actingAs(administratorFixture());
    $client->newQuery()->whereKey($client->id)->update(['revoked' => true]);
    expect(fn () => app(RestoreApplication::class)->handle($client))->toThrow(AuthorizationException::class);
    $client->newQuery()->whereKey($client->id)->update(['revoked' => false]);
    $this->mock(RevokeCredentials::class)->shouldReceive('forClient')->once()->andThrow(new RuntimeException('Test cleanup failure'));
    expect(fn () => app(RestoreApplication::class)->handle($client))->toThrow(RuntimeException::class);
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Suspended)->and(AuditLog::count())->toBe(0);
});

it('suspends machine clients and revokes credentials beyond one batch without affecting other clients', function (): void {
    $machine = app(ClientRepository::class)->createClientCredentialsGrantClient('Machine fixture');
    $machine->forceFill(['status' => OAuthClientStatus::Live, 'app_type' => OAuthAppType::Machine, 'allowed_scopes' => ['stats:read']])->save();
    $request = ['client_id' => $machine->id, 'client_secret' => $machine->plainSecret, 'grant_type' => 'client_credentials', 'scope' => 'stats:read'];
    $this->postJson('/oauth/token', $request)->assertOk();
    $tokens = [];
    $refreshTokens = [];
    for ($number = 0; $number < 501; $number++) {
        $identifier = str_pad((string) $number, 80, '0', STR_PAD_LEFT);
        $tokens[] = ['id' => $identifier, 'client_id' => $machine->id, 'scopes' => '[]', 'revoked' => false, 'expires_at' => now()->addHour()];
        $refreshTokens[] = ['id' => $identifier, 'access_token_id' => $identifier, 'revoked' => false, 'expires_at' => now()->addDay()];
    }
    DB::table('oauth_access_tokens')->insert($tokens);
    DB::table('oauth_refresh_tokens')->insert($refreshTokens);
    $this->actingAs(administratorFixture())->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post('/admin/apps/'.$machine->id.'/suspend', ['confirm' => true])->assertRedirect();
    expect(Passport::token()->newQuery()->where('client_id', $machine->id)->where('revoked', false)->count())->toBe(0)
        ->and(Passport::refreshToken()->newQuery()->where('revoked', false)->count())->toBe(0);
    $this->postJson('/oauth/token', $request)->assertStatus(401);
});

it('rolls back status revocations and audit if suspension cleanup fails', function (): void {
    $client = oauthClientFixture(User::factory()->create(), true);
    $this->actingAs(administratorFixture());
    $this->mock(RevokeCredentials::class)->shouldReceive('forClient')->once()->andThrow(new RuntimeException('Test cleanup failure'));
    expect(fn () => app(SuspendApplication::class)->handle($client))->toThrow(RuntimeException::class);
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Live)->and(AuditLog::count())->toBe(0);
});

it('requires verified admin access and confirmed two factor authentication on every admin route', function (): void {
    $client = oauthClientFixture(User::factory()->create(), true);
    $paths = ['/admin/apps', '/admin/apps/'.$client->id];
    foreach ($paths as $path) {
        $this->get($path)->assertRedirect('/login');
    }
    $this->post('/admin/apps/'.$client->id.'/suspend', ['confirm' => true])->assertRedirect('/login');
    $this->actingAs(User::factory()->create(['is_developer' => true]));
    foreach ($paths as $path) {
        $this->get($path)->assertForbidden();
        $refused = $this->get($path, inertiaHeaders())->assertForbidden();
        expect(inertiaPage($refused)['component'])->toBe('Error');
    }
    $this->post('/admin/apps/'.$client->id.'/suspend', ['confirm' => true])->assertForbidden();
    $admin = administratorFixture();
    $admin->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($admin)->get('/admin/apps')->assertRedirect('/email/verify');
    $admin->forceFill(['email_verified_at' => now(), 'two_factor_confirmed_at' => null])->save();
    $this->actingAs($admin);
    foreach ($paths as $path) {
        $this->get($path)->assertRedirect(route('account.security'));
        $this->get($path, inertiaHeaders())->assertRedirect(route('account.security'));
    }
    $this->post('/admin/apps/'.$client->id.'/suspend', ['confirm' => true])->assertRedirect(route('account.security'));
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Live);
});

it('paginates all owners applications and renders safe admin details without consuming secrets', function (): void {
    $admin = administratorFixture();
    $client = oauthClientFixture(User::factory()->create(), true);
    $client->forceFill(['name' => '<script>unsafe</script>'])->save();
    for ($number = 0; $number < 15; $number++) {
        oauthClientFixture(User::factory()->create(), true);
    }
    $encrypted = Crypt::encryptString($client->plainSecret);
    $this->actingAs($admin)->withSession(['developer.credentials.'.$client->id => $encrypted])
        ->get('/admin/apps')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->has('applications.data', 15)->where('applications.total', 16));
    $this->get('/admin/apps?page=2')->assertOk()->assertInertia(fn (Assert $page) => $page->has('applications.data', 1));
    $details = $this->get('/admin/apps/'.$client->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertDontSee('<script>unsafe</script>', false)
        ->assertInertia(fn (Assert $page) => $page->where('application.name', '<script>unsafe</script>')->where('canSuspend', true));
    assertPageLacks($details, $client->secret, $client->plainSecret, $encrypted);
    expect(session('developer.credentials.'.$client->id))->toBe($encrypted);
    $this->get('/admin/apps/missing')->assertNotFound();
});

it('requires recent password and explicit confirmation before suspension', function (): void {
    $client = oauthClientFixture(User::factory()->create(), true);
    $this->actingAs(administratorFixture())->post('/admin/apps/'.$client->id.'/suspend', ['confirm' => true])->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => now()->subSeconds(1801)->timestamp])
        ->post('/admin/apps/'.$client->id.'/suspend', ['confirm' => true])->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post('/admin/apps/'.$client->id.'/suspend')->assertRedirect(route('admin.apps.show', $client))->assertSessionHasErrors('confirm');
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Live)->and(AuditLog::count())->toBe(0);
});

it('suspends an app atomically and blocks existing tokens refresh pending codes and new sign ins', function (): void {
    $owner = User::factory()->create(['is_developer' => true]);
    $client = oauthClientFixture($owner, true);
    $other = oauthClientFixture($owner, true);
    $tokens = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $owner, $client)))->assertOk()->json();
    $otherTokens = $this->postJson('/oauth/token', oauthExchange($other, oauthCode($this, $owner, $other)))->assertOk()->json();
    $pending = oauthCode($this, $owner, $client);
    $admin = administratorFixture();
    $originalSecret = $client->secret;
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post('/admin/apps/'.$client->id.'/suspend', ['confirm' => true, 'status' => 'live', 'owner_id' => $admin->id])
        ->assertRedirect(route('admin.apps.show', $client))->assertHeader('Cache-Control', 'no-store, private');
    expect($client->fresh()->status)->toBe(OAuthClientStatus::Suspended)
        ->and($client->fresh()->secret)->toBe($originalSecret)->and($client->fresh()->owner_id)->toBe($owner->id)
        ->and(oauthBearerWorks($tokens['access_token']))->toBeFalse()
        ->and(oauthBearerWorks($otherTokens['access_token']))->toBeTrue()
        ->and(Passport::authCode()->newQuery()->where('client_id', $client->id)->where('revoked', false)->count())->toBe(0)
        ->and(Passport::token()->newQuery()->where('client_id', $client->id)->where('revoked', false)->count())->toBe(0);
    $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'client_secret' => $client->plainSecret, 'refresh_token' => $tokens['refresh_token']])->assertStatus(401);
    $this->postJson('/oauth/token', oauthExchange($client, $pending))->assertStatus(401);
    $this->get('/admin/apps/'.$client->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canSuspend', false)->where('canRestore', true));
    $this->post('/admin/apps/'.$client->id.'/suspend', ['confirm' => true])->assertForbidden();
    $audit = AuditLog::where('event', OAuthAuditEvent::ClientSuspended)->sole();
    expect($audit->user_id)->toBe($admin->id)->and($audit->client_id)->toBe($client->id);
    $this->actingAs($owner)->get(oauthAuthorizeUrl(oauthParameters($client)))->assertStatus(401);
    $this->get(route('developer.apps.edit', $client))->assertForbidden();
    $this->post(route('developer.apps.publish.store', $client), ['confirm' => true])->assertForbidden();
});

it('rechecks suspension policy on the locked current client and loses access after two factor removal', function (): void {
    $client = oauthClientFixture(User::factory()->create(), true);
    $admin = administratorFixture();
    $this->actingAs($admin);
    $client->newQuery()->whereKey($client->id)->update(['status' => OAuthClientStatus::Suspended]);
    try {
        app(SuspendApplication::class)->handle($client);
        $this->fail('A stale client should not authorize suspension.');
    } catch (AuthorizationException) {
        expect(AuditLog::count())->toBe(0);
    }
    $admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
    $this->actingAs($admin)->get('/admin/apps')->assertRedirect(route('account.security'));
});
