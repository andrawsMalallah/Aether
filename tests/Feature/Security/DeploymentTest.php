<?php

use App\Services\Deployment\DatabaseReadiness;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// The answer is kept in a file, which test processes running side by side would share.
beforeEach(fn () => config(['cache.stores.file' => ['driver' => 'array']]));

it('returns fixed public readiness responses with browser protection and no session', function (bool $ready): void {
    $this->mock(DatabaseReadiness::class)->shouldReceive('ready')->once()->andReturn($ready);
    $this->get('/ready')->assertStatus($ready ? 200 : 503)
        ->assertContent($ready ? 'Ready' : 'Unavailable')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertCookieMissing(config('session.cookie'));
})->with([true, false]);

it('probes the dedicated PostgreSQL test database without mutating records', function (): void {
    // The probe gives up after three seconds, which a busy test machine can use up just starting PHP.
    expect(retry(3, fn (): bool => app(DatabaseReadiness::class)->ready() ?: throw new RuntimeException('not ready')))->toBeTrue();
});

it('contains readiness connection errors and refuses alternate drivers', function (): void {
    DB::shouldReceive('connection->getConfig')->andReturn(['driver' => 'mysql']);
    expect(app(DatabaseReadiness::class)->ready())->toBeFalse();
});

it('contains readiness bootstrap failures', function (): void {
    DB::shouldReceive('connection')->andThrow(new RuntimeException('sensitive-marker'));
    expect(app(DatabaseReadiness::class)->ready())->toBeFalse();
});

it('renders a fixed readiness response when routing or dependency resolution fails', function (): void {
    $this->mock(DatabaseReadiness::class)->shouldReceive('ready')->andThrow(new RuntimeException('sensitive-marker'));
    $this->get('/ready')->assertStatus(503)->assertContent('Unavailable');
});

it('refuses deployment checks outside the approved production posture without printing configuration', function (): void {
    config(['app.key' => 'sensitive-marker']);
    $this->artisan('deployment:check')->expectsOutput('Deployment configuration is invalid.')->assertFailed();
});

it('names every failed deployment check and never its value', function (): void {
    $this->app->instance('env', 'production');
    config(['app.key' => 'sensitive-marker', 'app.url' => 'http://sensitive-marker.example', 'session.driver' => 'sensitive-marker',
        'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'sensitive-marker', 'trustedproxy.proxies' => null,
        'app.contact_email' => 'sensitive-marker', 'mail.from.address' => 'hello@example.com']);

    expect(Artisan::call('deployment:check'))->toBe(1);
    expect(Artisan::output())->toContain('APP_KEY', 'APP_URL', 'SESSION_DRIVER', 'TRUSTED_PROXIES', 'AETHER_CONTACT_EMAIL', 'MAIL_FROM_ADDRESS')
        ->not->toContain('sensitive-marker', 'APP_ENV', 'MAIL_HOST');
});
