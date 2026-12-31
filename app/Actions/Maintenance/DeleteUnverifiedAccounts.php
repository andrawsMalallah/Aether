<?php

namespace App\Actions\Maintenance;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** Removes accounts that never verified their email address, which also frees the address. */
class DeleteUnverifiedAccounts
{
    private const BATCH = 250;

    public function handle(): int
    {
        $total = 0;
        do {
            $deleted = DB::transaction(function (): int {
                // The lock settles a verification at this very moment: whichever comes first counts.
                $accounts = $this->abandoned()->orderBy('id')->limit(self::BATCH)->lock('for update skip locked')->pluck('email', 'id');
                if ($accounts->isEmpty()) {
                    return 0;
                }
                DB::table('sessions')->whereIn('user_id', $accounts->keys())->delete();
                DB::table('password_reset_tokens')->whereIn('email', $accounts->values())->delete();

                return User::whereKey($accounts->keys())->delete();
            });
            $total += $deleted;
        } while ($deleted > 0);

        return $total;
    }

    /** @return Builder<User> */
    private function abandoned(): Builder
    {
        $user = new User;

        // An unverified account cannot have an app, an approval or an export. If one does, something
        // unusual happened to it, so it is left for a person to look at.
        return User::query()->whereNull('email_verified_at')->whereNull('deletion_requested_at')->whereNull('anonymized_at')
            // Deleting a suspended account would let the same address register again.
            ->whereNull('suspended_at')
            ->where('is_admin', false)->where('created_at', '<', now()->subDays(config('retention.unverified_account_days')))
            ->whereNotExists(fn (QueryBuilder $clients): QueryBuilder => $clients->from('oauth_clients')
                ->where('owner_type', $user->getMorphClass())->whereColumn('oauth_clients.owner_id', 'users.id'))
            ->whereNotExists(fn (QueryBuilder $consents): QueryBuilder => $consents->from('consents')->whereColumn('consents.user_id', 'users.id'))
            ->whereNotExists(fn (QueryBuilder $exports): QueryBuilder => $exports->from('account_exports')->whereColumn('account_exports.user_id', 'users.id'));
    }
}
