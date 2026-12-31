<?php

namespace App\Actions\Maintenance;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\OAuthClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use RuntimeException;
use Throwable;

/** Removes apps that nobody restored in time. Their logos go with the unused files. */
class EraseDeletedApplications
{
    public function handle(): int
    {
        $erased = 0;
        $failed = 0;
        $this->due()->select('id')->chunkById(250, function (Collection $clients) use (&$erased, &$failed): void {
            foreach ($clients as $client) {
                try {
                    $erased += $this->erase($client->id);
                } catch (Throwable $exception) {
                    // One app that cannot be removed yet must not keep the others.
                    report($exception);
                    $failed++;
                }
            }
        });
        if ($failed > 0) {
            throw new RuntimeException('Some deleted apps could not be removed.');
        }

        return $erased;
    }

    private function erase(string $clientId): int
    {
        return DB::transaction(function () use ($clientId): int {
            // Asked again under the lock.
            $client = $this->due()->whereKey($clientId)->lockForUpdate()->first();
            if ($client === null) {
                return 0;
            }
            // Refresh tokens before access tokens, the order every other place locks them in.
            Passport::token()->newQuery()->where('client_id', $client->id)->select('id')->chunkById(250, function (Collection $tokens): void {
                Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokens->modelKeys())->delete();
                Passport::token()->newQuery()->whereIn('id', $tokens->modelKeys())->delete();
            });
            Passport::authCode()->newQuery()->where('client_id', $client->id)->delete();
            Consent::where('client_id', $client->id)->delete();
            // The log keeps only the client ID, so this entry says which app that was.
            AuditLog::create(['client_id' => $client->id, 'event' => OAuthAuditEvent::ClientErased, 'details' => ['name' => $client->name]]);
            $client->delete();

            return 1;
        });
    }

    /** @return Builder<OAuthClient> */
    private function due(): Builder
    {
        return OAuthClient::query()->where('revoked', true)->where('deleted_at', '<=', now()->subDays(OAuthClient::DAYS_TO_RESTORE));
    }
}
