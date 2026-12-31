<?php

namespace App\Actions\Maintenance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DeleteOldRecords
{
    private const BATCH = 1000;

    public function sessions(): int
    {
        return $this->delete(DB::table('sessions')->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->timestamp));
    }

    public function passwordResets(): int
    {
        $lifetime = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return $this->delete(DB::table('password_reset_tokens')->where('created_at', '<', now()->subMinutes($lifetime)), 'email');
    }

    public function signInCodes(): int
    {
        return $this->delete(DB::table('oauth_auth_codes')->where('expires_at', '<', $this->credentialLimit()));
    }

    /**
     * An expired refresh token is refused before anything looks at its record, so removing the record cannot
     * hide a stolen token. The access token's record stays for as long as a refresh token points to it:
     * that is how reuse of a refresh token is traced back to its sign-in.
     */
    public function tokens(): int
    {
        return $this->delete(DB::table('oauth_refresh_tokens')->where('expires_at', '<', $this->credentialLimit()))
            + $this->delete(DB::table('oauth_access_tokens')->where('expires_at', '<', $this->credentialLimit())
                ->whereNotExists(fn (Builder $refreshTokens): Builder => $refreshTokens->from('oauth_refresh_tokens')
                    ->whereColumn('oauth_refresh_tokens.access_token_id', 'oauth_access_tokens.id')));
    }

    public function auditLogs(): int
    {
        return $this->delete(DB::table('audit_logs')->where('created_at', '<', now()->subDays(config('retention.audit_days'))));
    }

    public function failedJobs(): int
    {
        return $this->delete(DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(config('retention.failed_job_days'))));
    }

    /** The database cache removes an expired entry only when it is read again, and rate limits rarely are. */
    public function cacheEntries(): int
    {
        return $this->delete(DB::table('cache')->where('expiration', '<=', now()->timestamp), 'key');
    }

    private function credentialLimit(): \DateTimeInterface
    {
        return now()->subDays(config('retention.credential_days'));
    }

    private function delete(Builder $expired, string $key = 'id'): int
    {
        $total = 0;
        do {
            $deleted = DB::transaction(function () use ($expired, $key): int {
                // Rows in use elsewhere are skipped, so the cleanup never makes a sign-in wait or deadlock.
                // The next run takes them.
                $keys = (clone $expired)->orderBy($key)->limit(self::BATCH)->lock('for update skip locked')->pluck($key);

                return $keys->isEmpty() ? 0 : (clone $expired)->whereIn($key, $keys)->delete();
            });
            $total += $deleted;
        } while ($deleted > 0);

        return $total;
    }
}
