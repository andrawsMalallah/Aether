<?php

namespace App\Services\OAuth;

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The web addresses that registered Browser applications call Aether from. */
class BrowserAppOrigins
{
    private const CACHE_KEY = 'oauth:browser-app-origins';

    // A safety net only, for changes made directly in the database.
    private const SECONDS_REMEMBERED = 60;

    /** Whether a Browser application that may be used has a return address at this origin. */
    public function include(string $origin): bool
    {
        // Anyone can send any origin, as often as they like. The apps are searched once, not for each request.
        return in_array($origin, Cache::remember(self::CACHE_KEY, self::SECONDS_REMEMBERED, $this->registered(...)), true);
    }

    /** Called whenever an app is saved, so a change counts at once. */
    public static function forget(): void
    {
        // Not before the change is saved for good, or another request could remember the old addresses again.
        DB::afterCommit(fn (): bool => Cache::forget(self::CACHE_KEY));
    }

    /** @return list<string> */
    private function registered(): array
    {
        return OAuthClient::query()
            ->where('app_type', OAuthAppType::Spa)
            ->where('revoked', false)
            ->whereIn('status', [OAuthClientStatus::Testing, OAuthClientStatus::Live])
            ->select(['id', 'redirect_uris'])
            ->lazyById()
            ->flatMap(fn (OAuthClient $client): array => array_map($this->originOf(...), $client->redirect_uris))
            ->unique()->values()->all();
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
