<?php

namespace App\Console\Commands;

use App\Services\OAuth\OidcKeys;
use App\Services\PrivateStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class CheckDeployment extends Command
{
    protected $signature = 'deployment:check';

    protected $description = 'Validate container configuration without contacting external services';

    public function handle(OidcKeys $keys): int
    {
        $failures = array_keys(array_filter($this->checks($keys), fn (callable $check): bool => ! $this->passes($check)));
        if ($failures === []) {
            $this->info('Deployment configuration accepted.');

            return self::SUCCESS;
        }
        $this->error('Deployment configuration is invalid.');
        foreach ($failures as $failure) {
            $this->line('- '.$failure);
        }

        return self::FAILURE;
    }

    /**
     * What must be true, keyed by the text shown when it is not. The texts are fixed: they name a setting,
     * never its value.
     *
     * @return array<string, callable(): bool>
     */
    private function checks(OidcKeys $keys): array
    {
        return [
            'APP_ENV must be production' => fn (): bool => app()->environment('production'),
            'APP_DEBUG must be false' => fn (): bool => config('app.debug') === false,
            'APP_KEY is missing or not valid' => fn (): bool => Crypt::getKey() !== '',
            'APP_URL must be a plain https address' => fn (): bool => $this->issuerIsValid(),
            'TRUSTED_PROXIES must name the hosting proxy' => fn (): bool => filled(config('trustedproxy.proxies')),
            'PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY are missing or do not match' => fn (): bool => $keys->jwks() !== [],
            'DB_CONNECTION must be pgsql' => fn (): bool => config('database.default') === 'pgsql',
            'SESSION_DRIVER must be database, on the main database' => fn (): bool => config('session.driver') === 'database'
                && $this->usesMainDatabase('session.connection'),
            'SESSION_SECURE_COOKIE must be true' => fn (): bool => config('session.secure') === true,
            'CACHE_STORE must be database, on the main database' => fn (): bool => config('cache.default') === 'database'
                && $this->usesMainDatabase('cache.stores.database.connection') && $this->usesMainDatabase('cache.stores.database.lock_connection'),
            'QUEUE_CONNECTION must be database, on the main database' => fn (): bool => config('queue.default') === 'database'
                && $this->usesMainDatabase('queue.connections.database.connection'),
            'DB_QUEUE must be default' => fn (): bool => config('queue.connections.database.queue') === 'default',
            'DB_QUEUE_RETRY_AFTER must be 90' => fn (): bool => (int) config('queue.connections.database.retry_after') === 90,
            'LOG_CHANNEL must be stderr' => fn (): bool => config('logging.default') === 'stderr',
            'MAIL_MAILER must be smtp or brevo' => fn (): bool => in_array(config('mail.default'), ['smtp', 'brevo'], true)
                && config('mail.mailers.'.config('mail.default').'.transport') === config('mail.default'),
            'MAIL_HOST is missing' => fn (): bool => config('mail.default') !== 'smtp' || filled(config('mail.mailers.smtp.host')),
            'BREVO_API_KEY is missing' => fn (): bool => config('mail.default') !== 'brevo' || filled(config('mail.mailers.brevo.key')),
            // Without its own sender every email would go out from an example address, or not at all.
            'MAIL_FROM_ADDRESS is missing or still an example' => fn (): bool => filled(config('mail.from.address'))
                && ! in_array(config('mail.from.address'), ['hello@example.com', 'hello@aether.test'], true),
            // The terms, the privacy policy and many emails send people to this address.
            'AETHER_CONTACT_EMAIL is missing or not an email address' => fn (): bool => filter_var(config('app.contact_email'), FILTER_VALIDATE_EMAIL) !== false,
            'AETHER_PRIVATE_DISK must be private_s3' => fn (): bool => config('filesystems.private_disk') === 'private_s3',
            'The AWS_ storage settings are incomplete or not valid' => fn (): bool => PrivateStorage::name() !== '',
            'AETHER_STORAGE_PREFIX is missing' => fn (): bool => filled(config('filesystems.disks.private_s3.root')),
            'A cache, storage or temporary folder is not writable' => fn (): bool => $this->foldersAreWritable(),
            'A required PHP extension is missing' => fn (): bool => $this->extensionsAreLoaded(),
        ];
    }

    /** @param callable(): bool $check */
    private function passes(callable $check): bool
    {
        try {
            return $check();
        } catch (Throwable) {
            // The message could contain the setting's value.
            return false;
        }
    }

    private function issuerIsValid(): bool
    {
        $issuer = config('oidc.issuer');

        return is_string($issuer) && filter_var($issuer, FILTER_VALIDATE_URL) !== false
            && parse_url($issuer, PHP_URL_SCHEME) === 'https' && ! parse_url($issuer, PHP_URL_USER)
            && ! parse_url($issuer, PHP_URL_PASS) && ! parse_url($issuer, PHP_URL_QUERY)
            && ! parse_url($issuer, PHP_URL_FRAGMENT) && $issuer === config('app.url');
    }

    private function usesMainDatabase(string $setting): bool
    {
        return in_array(config($setting), [null, '', 'pgsql'], true);
    }

    private function foldersAreWritable(): bool
    {
        foreach (['bootstrap/cache', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views'] as $directory) {
            if (! is_writable(base_path($directory))) {
                return false;
            }
        }

        return is_writable(sys_get_temp_dir());
    }

    private function extensionsAreLoaded(): bool
    {
        foreach (['pcntl', 'pdo_pgsql', 'mbstring', 'openssl', 'fileinfo', 'dom', 'SimpleXML', 'xml', 'curl', 'sodium', 'gd', 'Zend OPcache'] as $extension) {
            if (! extension_loaded($extension)) {
                return false;
            }
        }

        return in_array('argon2id', password_algos(), true);
    }
}
