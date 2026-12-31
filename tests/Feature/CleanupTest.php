<?php

use App\Actions\Maintenance\DeleteUnusedFiles;
use App\Enums\AccountExportStatus;
use App\Enums\OAuthAuditEvent;
use App\Models\AccountExport;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->freezeTime();
    Storage::fake('local');
    config(['session.driver' => 'database', 'session.connection' => null, 'session.lifetime' => 120]);
});

/** An access token and its refresh token, both expired for the given number of days. */
function expiredTokenPair(User $user, OAuthClient $client, int $accessDays = 31, int $refreshDays = 31): string
{
    $tokenId = Str::random(80);
    DB::table('oauth_access_tokens')->insert(['id' => $tokenId, 'client_id' => $client->id, 'user_id' => $user->id,
        'auth_code_id' => Str::random(80), 'scopes' => '[]', 'revoked' => true, 'expires_at' => now()->subDays($accessDays)]);
    DB::table('oauth_refresh_tokens')->insert(['id' => Str::random(80), 'access_token_id' => $tokenId,
        'revoked' => true, 'expires_at' => now()->subDays($refreshDays)]);

    return $tokenId;
}

function auditEntryFrom(DateTimeInterface $time): AuditLog
{
    $entry = AuditLog::create(['event' => OAuthAuditEvent::LoginFailed]);
    $entry->forceFill(['created_at' => $time])->save();

    return $entry;
}

function unverifiedAccount(int $ageInDays): User
{
    return User::factory()->unverified()->create(['created_at' => now()->subDays($ageInDays)]);
}

it('removes records past their time and keeps the ones on the limit or newer', function (): void {
    $user = User::factory()->create();
    $client = oauthClientFixture();
    foreach (['past' => -1, 'limit' => 0, 'newer' => 1] as $label => $seconds) {
        DB::table('sessions')->insert(['id' => $label, 'payload' => 'x', 'last_activity' => now()->subMinutes(120)->addSeconds($seconds)->timestamp]);
        DB::table('password_reset_tokens')->insert(['email' => $label.'@example.test', 'token' => 'x', 'created_at' => now()->subMinutes(60)->addSeconds($seconds)]);
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => $label,
            'payload' => 'x', 'exception' => 'x', 'failed_at' => now()->subDays(30)->addSeconds($seconds)]);
        DB::table('oauth_auth_codes')->insert(['id' => str_pad($label, 80, 'x'), 'client_id' => $client->id, 'user_id' => $user->id,
            'scopes' => '[]', 'revoked' => true, 'expires_at' => now()->subDays(30)->addSeconds($seconds)]);
        auditEntryFrom(now()->subDays(365)->addSeconds($seconds));
        DB::table('cache')->insert(['key' => $label, 'value' => 'x', 'expiration' => now()->timestamp + $seconds]);
    }

    $this->artisan('cleanup:run')->assertSuccessful();

    expect(DB::table('sessions')->pluck('id')->all())->toEqualCanonicalizing(['limit', 'newer'])
        ->and(DB::table('password_reset_tokens')->pluck('email')->all())->toEqualCanonicalizing(['limit@example.test', 'newer@example.test'])
        ->and(DB::table('failed_jobs')->pluck('queue')->all())->toEqualCanonicalizing(['limit', 'newer'])
        ->and(DB::table('oauth_auth_codes')->count())->toBe(2)
        ->and(AuditLog::count())->toBe(2)
        // A cache entry ends at its time, not after it.
        ->and(DB::table('cache')->pluck('key')->all())->toBe(['newer']);
});

it('removes everything that is due in one run, however much there is', function (): void {
    DB::table('audit_logs')->insert(array_fill(0, 1001, ['event' => 'login.failed', 'created_at' => now()->subDays(366)]));
    $user = User::factory()->create();
    $client = oauthClientFixture();
    foreach (range(1, 25) as $number) {
        expiredTokenPair($user, $client);
    }

    $this->artisan('cleanup:run')->assertSuccessful();

    expect(AuditLog::count())->toBe(0)->and(DB::table('oauth_access_tokens')->count())->toBe(0)
        ->and(DB::table('oauth_refresh_tokens')->count())->toBe(0);
});

it('keeps an access token record for as long as its refresh token is kept', function (): void {
    $user = User::factory()->create();
    $client = oauthClientFixture();
    $refreshStillWorks = expiredTokenPair($user, $client, refreshDays: -5);
    $refreshEndedRecently = expiredTokenPair($user, $client, refreshDays: 29);
    $accessEndedRecently = expiredTokenPair($user, $client, accessDays: 1);
    expiredTokenPair($user, $client);
    $machineToken = Str::random(80);
    foreach ([$machineToken => now()->subDays(31), 'recent'.Str::random(74) => now()->subDays(29), 'endless'.Str::random(73) => null] as $tokenId => $expiry) {
        DB::table('oauth_access_tokens')->insert(['id' => $tokenId, 'client_id' => $client->id, 'scopes' => '[]', 'revoked' => false, 'expires_at' => $expiry]);
    }

    $this->artisan('cleanup:run')->assertSuccessful();

    expect(DB::table('oauth_access_tokens')->whereNotNull('user_id')->pluck('id')->all())
        ->toEqualCanonicalizing([$refreshStillWorks, $refreshEndedRecently, $accessEndedRecently])
        ->and(DB::table('oauth_access_tokens')->whereNull('user_id')->count())->toBe(2)
        ->and(DB::table('oauth_access_tokens')->where('id', $machineToken)->exists())->toBeFalse()
        ->and(DB::table('oauth_refresh_tokens')->count())->toBe(2);
});

it('still notices a reused refresh token after a cleanup', function (): void {
    $user = User::factory()->create();
    $client = oauthClientFixture();
    $original = $this->postJson('/oauth/token', oauthExchange($client, oauthCode($this, $user, $client)))->assertOk()->json();
    $parameters = ['grant_type' => 'refresh_token', 'client_id' => $client->id];
    $successor = $this->postJson('/oauth/token', $parameters + ['refresh_token' => $original['refresh_token']])->assertOk()->json();
    DB::table('oauth_access_tokens')->where('revoked', true)->update(['expires_at' => now()->subDays(31)]);

    $this->artisan('cleanup:run')->assertSuccessful();

    expect(oauthBearerWorks($successor['access_token']))->toBeTrue();
    $this->postJson('/oauth/token', $parameters + ['refresh_token' => $original['refresh_token']])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    expect(oauthBearerWorks($successor['access_token']))->toBeFalse()
        ->and(AuditLog::where('event', OAuthAuditEvent::RefreshReplayed)->count())->toBe(1);
});

it('keeps a session that is used again just before it would be removed', function (): void {
    DB::table('sessions')->insert(['id' => 'renewed', 'payload' => 'x', 'last_activity' => now()->subHours(3)->timestamp]);
    $renewed = false;
    DB::connection()->beforeExecuting(function (string $sql) use (&$renewed): void {
        if (! $renewed && str_contains($sql, '"sessions"')) {
            $renewed = true;
            DB::table('sessions')->update(['last_activity' => now()->timestamp]);
        }
    });

    $this->artisan('cleanup:run')->assertSuccessful();

    expect($renewed)->toBeTrue()->and(DB::table('sessions')->count())->toBe(1);
});

it('removes accounts that never verified their email after 30 days, and frees the address', function (): void {
    $old = unverifiedAccount(31);
    $recent = unverifiedAccount(29);
    $verified = User::factory()->create(['created_at' => now()->subDays(400)]);
    DB::table('sessions')->insert(['id' => 'old-account', 'user_id' => $old->id, 'payload' => 'x', 'last_activity' => now()->timestamp]);
    DB::table('password_reset_tokens')->insert(['email' => $old->email, 'token' => 'x', 'created_at' => now()]);

    $this->artisan('cleanup:run')->assertSuccessful();

    expect(User::pluck('id')->all())->toEqualCanonicalizing([$recent->id, $verified->id])
        ->and(DB::table('sessions')->count())->toBe(0)->and(DB::table('password_reset_tokens')->count())->toBe(0);
    expect(User::factory()->create(['email' => $old->email])->id)->not->toBe($old->id);
});

it('never removes an unverified account that something else depends on', function (string $reason): void {
    $account = unverifiedAccount(31);
    match ($reason) {
        'administrator' => $account->forceFill(['is_admin' => true])->save(),
        'owns an app' => oauthClientFixture($account),
        'approved an app' => Consent::create(['user_id' => $account->id, 'client_id' => oauthClientFixture()->id, 'scopes' => [], 'granted_at' => now()]),
        'has an export' => AccountExport::create(['user_id' => $account->id, 'status' => AccountExportStatus::Ready, 'expires_at' => now()->addDay()]),
        'waits for deletion' => $account->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addDay()])->save(),
    };

    $this->artisan('cleanup:run')->assertSuccessful();

    expect($account->fresh())->not->toBeNull();
})->with(['administrator', 'owns an app', 'approved an app', 'has an export', 'waits for deletion']);

it('erases an account whose waiting time has ended and leaves the others', function (): void {
    [$due, $waiting, $cancelled] = User::factory()->count(3)->create()->all();
    $due->forceFill(['deletion_requested_at' => now()->subDays(30), 'deletion_due_at' => now()])->save();
    $waiting->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addSecond()])->save();

    $this->artisan('cleanup:run')->assertSuccessful();
    $this->artisan('cleanup:run')->assertSuccessful();

    expect($due->fresh()->anonymized_at)->not->toBeNull()->and($due->fresh()->email)->toEndWith('@accounts.invalid')
        ->and($waiting->fresh()->email)->toBe($waiting->email)->and($cancelled->fresh()->email)->toBe($cancelled->email)
        ->and(AuditLog::where('event', OAuthAuditEvent::AccountDeleted)->count())->toBe(1);
});

it('removes deleted apps after 30 days with their logo, tokens and approvals, and keeps the log', function (): void {
    $owner = User::factory()->create();
    $disk = Storage::disk('local');
    $deletedApp = function (string $name, DateTimeInterface $deletedAt) use ($owner, $disk): OAuthClient {
        $client = oauthClientFixture($owner, true);
        $client->forceFill(['name' => $name, 'revoked' => true, 'deleted_at' => $deletedAt, 'logo_path' => "oauth-client-logos/{$name}.png"])->save();
        $disk->put($client->logo_path, 'x');
        // Still fresh, so the step for old tokens would leave it alone.
        expiredTokenPair($owner, $client, accessDays: -1, refreshDays: -1);
        DB::table('oauth_auth_codes')->insert(['id' => Str::random(80), 'client_id' => $client->id, 'user_id' => $owner->id, 'scopes' => '[]', 'revoked' => true, 'expires_at' => now()]);
        Consent::create(['user_id' => $owner->id, 'client_id' => $client->id, 'scopes' => ['openid'], 'granted_at' => now()]);
        AuditLog::create(['client_id' => $client->id, 'event' => OAuthAuditEvent::ClientDeleted]);

        return $client;
    };
    $this->travel(2)->days();
    $due = $deletedApp('due', now()->subDays(30));
    $waiting = $deletedApp('waiting', now()->subDays(30)->addSecond());
    // Without a date nobody knows how long it has been deleted, so a person has to look at it.
    $undated = oauthClientFixture($owner);
    $undated->forceFill(['revoked' => true])->save();
    $active = oauthClientFixture($owner);
    foreach (['due', 'waiting'] as $name) {
        touch($disk->path("oauth-client-logos/{$name}.png"), now()->subDays(2)->timestamp);
    }

    $this->artisan('cleanup:run')->expectsOutput('Deleted apps: 1')->assertSuccessful();
    $this->artisan('cleanup:run')->expectsOutput('Deleted apps: 0')->assertSuccessful();

    expect(OAuthClient::pluck('id')->all())->toEqualCanonicalizing([$waiting->id, $undated->id, $active->id]);
    foreach (['oauth_access_tokens', 'oauth_auth_codes', 'consents'] as $table) {
        expect(DB::table($table)->pluck('client_id')->all())->toBe([$waiting->id], $table);
    }
    expect(DB::table('oauth_refresh_tokens')->count())->toBe(1)
        ->and(AuditLog::where('client_id', $due->id)->where('event', OAuthAuditEvent::ClientDeleted)->exists())->toBeTrue()
        ->and(AuditLog::where('event', OAuthAuditEvent::ClientErased)->sole()->only(['client_id', 'details']))->toBe(['client_id' => $due->id, 'details' => ['name' => 'due']]);
    $disk->assertMissing('oauth-client-logos/due.png')->assertExists('oauth-client-logos/waiting.png');
});

it('removes files nothing refers to and keeps current, recent and unknown ones', function (): void {
    $disk = Storage::disk('local');
    User::factory()->create()->forceFill(['avatar_path' => 'avatars/current.png'])->save();
    oauthClientFixture()->forceFill(['logo_path' => 'oauth-client-logos/current.png'])->save();
    oauthClientFixture()->forceFill(['logo_path' => 'oauth-client-logos/deleted-app.png', 'revoked' => true])->save();
    $export = AccountExport::create(['user_id' => User::factory()->create()->id, 'status' => AccountExportStatus::Ready, 'expires_at' => now()->addDays(9)]);
    $kept = ['avatars/current.png', 'oauth-client-logos/current.png', 'oauth-client-logos/deleted-app.png',
        $export->relativePath(), 'account-exports/notes.txt', 'something-else/file.txt'];
    $unused = ['avatars/replaced.png', 'oauth-client-logos/replaced.png', 'account-exports/'.Str::uuid().'.json'];
    foreach ([...$kept, ...$unused] as $path) {
        $disk->put($path, 'x');
    }

    // Uploads save the file before the record that names it, so a new file is left alone for a day.
    $this->artisan('cleanup:run')->assertSuccessful();
    $disk->assertExists([...$kept, ...$unused]);

    $this->travel(2)->days();
    $this->artisan('cleanup:run')->assertSuccessful();
    $disk->assertExists($kept)->assertMissing($unused);
});

it('finishes the other steps when one fails, and says which one without the reason', function (): void {
    auditEntryFrom(now()->subDays(366));
    $files = Mockery::mock(DeleteUnusedFiles::class);
    $files->shouldReceive('handle')->andThrow(new RuntimeException('sensitive-marker'));
    $this->app->instance(DeleteUnusedFiles::class, $files);

    expect(Artisan::call('cleanup:run'))->toBe(1);

    expect(Artisan::output())->toContain('Audit log entries: 1', 'Unused files: not finished')->not->toContain('sensitive-marker')
        ->and(AuditLog::count())->toBe(0);
});

it('runs once a week and is the only cleanup there is', function (): void {
    $events = collect(Schedule::events());

    expect($events)->toHaveCount(1)
        ->and($events[0]->command)->toContain('cleanup:run')
        ->and($events[0]->expression)->toBe('20 3 * * 0')
        ->and($events[0]->onOneServer)->toBeTrue()->and($events[0]->withoutOverlapping)->toBeTrue()
        ->and($events[0]->filtersPass($this->app))->toBeTrue()
        ->and(array_keys(Artisan::all()))->not->toContain('retention:prune', 'accounts:finalize-deletions', 'account-exports:prune');
});
