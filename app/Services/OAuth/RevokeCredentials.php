<?php

namespace App\Services\OAuth;

use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Passport\Passport;

/**
 * Ends pending codes and all tokens. Call it only inside the transaction that holds the lock issuance takes too:
 * the app's row, or the person's row for forUser().
 */
class RevokeCredentials
{
    public function forClient(OAuthClient $client): void
    {
        $this->revoke(['client_id' => $client->id]);
    }

    public function forUser(User $user): void
    {
        $this->revoke(['user_id' => $user->id]);
    }

    /** Leaves the access of everyone else in this app alone. */
    public function forUserInClient(User $user, OAuthClient $client): void
    {
        $this->revoke(['client_id' => $client->id, 'user_id' => $user->id]);
    }

    /** @param non-empty-array<'client_id'|'user_id', int|string> $holder */
    private function revoke(array $holder): void
    {
        Passport::authCode()->newQuery()->where($holder)->update(['revoked' => true]);
        Passport::token()->newQuery()->where($holder)->select('id')
            ->chunkById(500, function (Collection $tokens): void {
                $identifiers = $tokens->modelKeys();
                // Refresh tokens first, the order in which issuance locks them. Another order could deadlock.
                Passport::refreshToken()->newQuery()->whereIn('access_token_id', $identifiers)->update(['revoked' => true]);
                Passport::token()->newQuery()->whereIn('id', $identifiers)->update(['revoked' => true]);
            });
    }
}
