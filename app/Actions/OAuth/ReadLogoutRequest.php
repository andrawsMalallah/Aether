<?php

namespace App\Actions\OAuth;

use App\Models\OAuthClient;
use App\Services\OAuth\ReadToken;
use App\Support\ReturnAddress;

/** Which app asks to sign someone out, and where that person may go afterwards. */
class ReadLogoutRequest
{
    public function __construct(private ReadToken $reader) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{client: OAuthClient|null, returnUrl: string|null} returnUrl only for an address the app registered
     */
    public function handle(array $data): array
    {
        $client = $this->client($data);
        $address = $data['post_logout_redirect_uri'] ?? null;

        return [
            'client' => $client,
            'returnUrl' => $client !== null && $address !== null && $client->acceptsLogoutAddress($address)
                ? ReturnAddress::with($address, ['state' => $data['state'] ?? null]) : null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function client(array $data): ?OAuthClient
    {
        $clientId = $data['client_id'] ?? null;
        if (isset($data['id_token_hint'])) {
            $clientFromToken = $this->reader->identity($data['id_token_hint'])['client_id'] ?? null;
            // A token that is not Aether's, or that belongs to another app than the one that asks.
            if ($clientFromToken === null || ($clientId !== null && $clientId !== $clientFromToken)) {
                return null;
            }
            $clientId = $clientFromToken;
        }
        $client = $clientId === null ? null : OAuthClient::query()->find($clientId);

        return $client?->usable() ? $client : null;
    }
}
