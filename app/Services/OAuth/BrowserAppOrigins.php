<?php

namespace App\Services\OAuth;

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;

/** The web addresses that registered Browser applications call Aether from. */
class BrowserAppOrigins
{
    /** Whether a Browser application that may be used has a return address at this origin. */
    public function include(string $origin): bool
    {
        // The header is whatever the caller sent, so only a well-formed origin reaches the database.
        if (! preg_match('#\Ahttps?://(\[::1\]|[a-z0-9.\-]+)(:[0-9]{1,5})?\z#', $origin, $parts)) {
            return false;
        }

        return OAuthClient::query()
            ->where('app_type', OAuthAppType::Spa)
            ->where('revoked', false)
            ->whereIn('status', [OAuthClientStatus::Testing, OAuthClientStatus::Live])
            // Only narrows the search, ignoring case. The exact comparison below decides.
            ->whereLike('redirect_uris', '%'.$parts[1].'%')
            ->select(['id', 'redirect_uris'])
            ->lazyById()
            ->contains(fn (OAuthClient $client): bool => in_array($origin, array_map($this->originOf(...), $client->redirect_uris), true));
    }

    /** An address's origin as a browser writes it: lower case, without the scheme's usual port. */
    private function originOf(string $address): string
    {
        $parts = parse_url($address);
        $scheme = strtolower($parts['scheme'] ?? '');
        $port = $parts['port'] ?? null;
        $usualPort = ['http' => 80, 'https' => 443][$scheme] ?? null;

        return $scheme.'://'.strtolower($parts['host'] ?? '').($port === null || $port === $usualPort ? '' : ':'.$port);
    }
}
