<?php

namespace App\Services\Deployment;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;

/**
 * Remembers the last answer of DatabaseReadiness. Anyone can ask for it, and each check starts a PHP process,
 * so there is one check at a time and at most one every ten seconds.
 */
class RecentReadiness
{
    private const KEY = 'readiness';

    private const SECONDS_CURRENT = 10;

    public function __construct(private DatabaseReadiness $database) {}

    public function ready(): bool
    {
        // A file, because the usual cache is in the very database this is about.
        $answers = Cache::store('file');
        $last = $answers->get(self::KEY);
        if ($last !== null && now()->timestamp - $last['checked_at'] < self::SECONDS_CURRENT) {
            return $last['ready'];
        }

        // Released on its own should the process die during the check, which takes three seconds at most.
        $store = $answers->getStore();
        assert($store instanceof LockProvider);
        $check = $store->lock(self::KEY.':check', self::SECONDS_CURRENT);
        if (! $check->get()) {
            return $last['ready'] ?? false;
        }
        try {
            $ready = $this->database->ready();
            $answers->put(self::KEY, ['ready' => $ready, 'checked_at' => now()->timestamp], 60);

            return $ready;
        } finally {
            $check->release();
        }
    }
}
