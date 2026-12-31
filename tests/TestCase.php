<?php

namespace Tests;

use App\Models\User;
use App\Services\Authentication\TwoFactorProof;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use PDO;
use phpseclib4\Crypt\RSA;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(Authenticatable $user, $guard = null): static
    {
        parent::actingAs($user, $guard);
        if ($guard === null || $guard === 'web') {
            // actingAs bypasses Login events; simulate the session context a real login records.
            $this->withSession(['oidc' => ['auth_time' => now()->timestamp, 'user_id' => (string) $user->getAuthIdentifier()]]);
            if ($user instanceof User && $user->hasEnabledTwoFactorAuthentication()) {
                $this->withSession([TwoFactorProof::SESSION_KEY => $user->id]);
            }
        }

        return $this;
    }

    public function createApplication(): Application
    {
        $application = require dirname(__DIR__).'/bootstrap/app.php';

        // Load only the checked-in template; PHPUnit and CI provide isolated overrides.
        $application->loadEnvironmentFrom('.env.example');
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $application->make(Kernel::class)->bootstrap();

        // Every test starts a new application, and on Windows a new database connection costs about 150 ms.
        // Keeping it open between tests leaks nothing: each test's writes are rolled back.
        $application['config']->set('database.connections.pgsql.options', [PDO::ATTR_PERSISTENT => true]);

        return $application;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Test requests use an ephemeral key, never a developer or production key.
        config(['app.key' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher')))]);

        // Every feature suite needs isolated signing keys, including clean CI checkouts.
        static $signingKeys;
        $signingKeys ??= RSA::createKey(2048);
        config(['passport.private_key' => (string) $signingKeys, 'passport.public_key' => (string) $signingKeys->getPublicKey()]);

        Http::preventStrayRequests();
        // Exercise Laravel's real breach validator with deterministic k-anonymity responses.
        Http::fake(['api.pwnedpasswords.com/range/*' => Http::response(substr(strtoupper(sha1('password123')), 5).":100000\n")]);
    }
}
