<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class RevokeAetherExampleToken implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 60;

    public function __construct(private string $accessToken) {}

    public function handle(): void
    {
        try {
            $response = Http::asForm()->connectTimeout(5)->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->post(rtrim(config('oidc.connections.aether.base_url'), '/').'/oauth/revoke', [
                    'client_id' => config('oidc.connections.aether.client_id'),
                    'client_secret' => config('oidc.connections.aether.client_secret'),
                    'token' => $this->accessToken,
                    'token_type_hint' => 'access_token',
                ]);
            if ($response->successful()) {
                return;
            }
        } catch (Throwable) {
            // HTTP exceptions can contain credentials; do not retain their context.
        }

        throw new RuntimeException('Aether credential cleanup is unavailable.');
    }
}
