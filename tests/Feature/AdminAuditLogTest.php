<?php

use App\Actions\Admin\ListAuditLogs;
use App\Enums\OAuthAuditEvent;
use App\Http\Resources\AdminAuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create(['is_admin' => true, 'two_factor_secret' => Crypt::encryptString('audit-test-only'), 'two_factor_confirmed_at' => now()]);
});

it('lists and filters the new security and token audit events without extra stored metadata', function (): void {
    foreach ([OAuthAuditEvent::LoginSucceeded, OAuthAuditEvent::LoginLockedOut, OAuthAuditEvent::TwoFactorEnabled,
        OAuthAuditEvent::RecoveryCodesRegenerated, OAuthAuditEvent::PasswordReset, OAuthAuditEvent::EmailVerified,
        OAuthAuditEvent::TokenIssued, OAuthAuditEvent::TokenRefreshed] as $event) {
        AuditLog::create(['user_id' => $this->admin->id, 'event' => $event]);
    }
    $this->actingAs($this->admin)->get('/admin/audit?event=token.refreshed')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/audit/Index')
            ->where('logs.total', 1)->where('logs.data.0.event', 'token.refreshed')
            ->where('events', fn ($events): bool => collect($events)->keys()->all() === array_column(OAuthAuditEvent::cases(), 'value')));
});

it('requires verified administrator and confirmed two factor and exposes no audit writes', function (): void {
    $this->get('/admin/audit')->assertRedirect('/login');
    $this->actingAs(User::factory()->create(['is_developer' => true]))->get('/admin/audit')->assertForbidden();
    $this->get('/admin/audit', inertiaHeaders())->assertForbidden();
    $this->admin->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($this->admin)->get('/admin/audit')->assertRedirect('/email/verify');
    $this->admin->forceFill(['email_verified_at' => now(), 'two_factor_confirmed_at' => null])->save();
    $this->actingAs($this->admin)->get('/admin/audit')->assertRedirect(route('account.security'));
    $this->get('/admin/audit', inertiaHeaders())->assertRedirect(route('account.security'));
    $this->admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($this->admin)->get('/admin/audit')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->post('/admin/audit')->assertStatus(405);
    $this->delete('/admin/audit')->assertStatus(405);
});

it('shows safe escaped event metadata and preserves unavailable or absent record references', function (): void {
    $actor = User::factory()->create(['name' => '<script>actor</script>']);
    $client = oauthClientFixture($actor, true);
    $client->forceFill(['name' => '<script>client</script>'])->save();
    AuditLog::create(['user_id' => $actor->id, 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientSuspended]);
    AuditLog::create(['user_id' => 99999, 'client_id' => (string) Str::uuid(), 'event' => OAuthAuditEvent::ClientRestored]);
    AuditLog::create(['event' => OAuthAuditEvent::CodeReplayed]);
    DB::table('audit_logs')->insert(['event' => 'historical.event', 'created_at' => now()]);
    $response = $this->actingAs($this->admin)->get('/admin/audit')->assertOk()
        ->assertDontSee('<script>actor</script>', false)->assertDontSee('<script>client</script>', false);
    $logs = collect(inertiaProps($response)['logs']['data'])->keyBy('event');
    expect($logs['client.suspended'])->toMatchArray(['actor_name' => '<script>actor</script>', 'client_name' => '<script>client</script>', 'client_exists' => true])
        ->and($logs['client.restored'])->toMatchArray(['actor_id' => 99999, 'actor_name' => null, 'client_name' => null, 'client_exists' => false])
        ->and($logs['client.restored']['client_id'])->not->toBeNull()
        ->and($logs[OAuthAuditEvent::CodeReplayed->value])->toMatchArray(['actor_id' => null, 'client_id' => null])
        ->and($logs)->toHaveKey('historical.event');
    assertPageLacks($response, $actor->password, $client->secret, $client->plainSecret);
    expect(AuditLog::count())->toBe(4);
});

it('combines exact action app actor and inclusive UTC dates without leaking adjacent events', function (): void {
    $actor = User::factory()->create();
    $client = oauthClientFixture($actor, true);
    foreach (['2026-10-14 23:59:59', '2026-10-15 00:00:00', '2026-10-15 23:59:59', '2026-10-16 00:00:00'] as $time) {
        $log = new AuditLog(['user_id' => $actor->id, 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientSuspended]);
        $log->created_at = $time;
        $log->save();
    }
    AuditLog::create(['user_id' => $actor->id, 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientRestored]);
    $filters = ['event' => 'client.suspended', 'client_id' => $client->id, 'actor' => $actor->email, 'from' => '2026-10-15', 'to' => '2026-10-15'];
    $this->actingAs($this->admin)->get('/admin/audit?'.http_build_query($filters))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('logs.total', 2)->where('logs.data.0.time', '2026-10-15T23:59:59+00:00'));
    $filters['actor'] = (string) $actor->id;
    $this->get('/admin/audit?'.http_build_query($filters))->assertOk()->assertInertia(fn (Assert $page) => $page->where('logs.total', 2));
    $this->get('/admin/audit?'.http_build_query(['to' => '2026-10-14']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('logs.total', 1));
    $this->get('/admin/audit?actor=nobody%40example.test')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 0)->where('filters.actor', 'nobody@example.test'));
});

it('paginates newest first with a stable id tie break and preserves only validated filters', function (): void {
    // PostgreSQL sequences survive rolled-back tests; never assume this fixture starts at ID 1.
    AuditLog::create(['event' => OAuthAuditEvent::ClientUpdated]);
    $identifiers = [];
    for ($number = 0; $number < 16; $number++) {
        $log = new AuditLog(['user_id' => $this->admin->id, 'event' => OAuthAuditEvent::ClientSuspended]);
        $log->created_at = '2026-10-15 10:00:00';
        $log->save();
        $identifiers[] = $log->id;
    }
    $newestIdentifier = $identifiers[15];
    $oldestIdentifier = $identifiers[0];
    $response = $this->actingAs($this->admin)->get('/admin/audit?event=client.suspended&actor='.$this->admin->id.'&unrelated=discard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('logs.total', 16)->has('logs.data', 15)->where('logs.data.0.id', $newestIdentifier));
    parse_str(parse_url(inertiaProps($response)['logs']['next_page_url'], PHP_URL_QUERY), $query);
    expect($query)->toBe(['event' => 'client.suspended', 'actor' => (string) $this->admin->id, 'page' => '2']);
    $this->get('/admin/audit?event=client.suspended&page=2')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.id', $oldestIdentifier));
});

it('eager loads only display fields with a bounded number of queries', function (): void {
    $client = oauthClientFixture($this->admin, true);
    for ($number = 0; $number < 12; $number++) {
        AuditLog::create(['user_id' => $this->admin->id, 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientUpdated]);
    }
    $this->actingAs($this->admin);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $logs = app(ListAuditLogs::class)->handle();
    foreach ($logs as $log) {
        expect(array_keys($log->actor->getAttributes()))->toBe(['id', 'name', 'email'])
            ->and(array_keys($log->client->getAttributes()))->toBe(['id', 'name']);
        (new AdminAuditLogResource($log))->resolve();
    }
    expect(count(DB::getQueryLog()))->toBe(4);
    DB::disableQueryLog();
});

it('rejects invalid audit filters without scalar input errors or redirect loops', function (array $filters, string $field): void {
    $this->actingAs($this->admin)->get('/admin/audit?'.http_build_query($filters))->assertRedirect(route('admin.audit.index'));
    $page = $this->get('/admin/audit')->assertOk();
    expect(inertiaPage($page)['component'])->toBe('admin/audit/Index')->and(inertiaProps($page)['errors'])->toHaveKey($field);
})->with([
    'event array' => [['event' => ['client.suspended']], 'event'],
    'unknown event' => [['event' => 'not-recorded'], 'event'],
    'client array' => [['client_id' => ['bad']], 'client_id'],
    'invalid client' => [['client_id' => 'bad'], 'client_id'],
    'actor array' => [['actor' => ['bad']], 'actor'],
    'long actor' => [['actor' => str_repeat('a', 256)], 'actor'],
    'date array' => [['from' => ['bad']], 'from'],
    'invalid date' => [['from' => '2026-02-30'], 'from'],
    'reverse range' => [['from' => '2026-10-16', 'to' => '2026-10-15'], 'to'],
    'page array' => [['page' => [2]], 'page'],
]);

it('returns no matches for out of range numeric actors through HTTP and direct action calls', function (string $identifier): void {
    AuditLog::create(['user_id' => $this->admin->id, 'event' => OAuthAuditEvent::ClientUpdated]);
    $this->actingAs($this->admin)->get('/admin/audit?'.http_build_query(['actor' => $identifier]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('logs.total', 0));
    expect(app(ListAuditLogs::class)->handle(['actor' => $identifier])->total())->toBe(0);
})->with([
    'above bigint maximum' => '9223372036854775808',
    'longest accepted numeric filter' => str_repeat('9', 255),
    'padded overflow' => '0009223372036854775808',
]);

it('preserves numeric actor boundary leading zero and email searches', function (): void {
    $boundary = User::factory()->create(['id' => '9223372036854775807']);
    AuditLog::create(['user_id' => $boundary->id, 'event' => OAuthAuditEvent::ClientUpdated]);
    $this->actingAs($this->admin);
    foreach ([(string) $boundary->id, '000'.$boundary->id, $boundary->email] as $identifier) {
        $this->get('/admin/audit?'.http_build_query(['actor' => $identifier]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('logs.total', 1));
    }
});
