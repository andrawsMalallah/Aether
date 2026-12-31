<?php

namespace App\Actions\Account;

use App\Models\Consent;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class ListConnectedApps
{
    /** @return LengthAwarePaginator<int, Consent> */
    public function handle(User $user): LengthAwarePaginator
    {
        Gate::authorize('viewConnectedApps', $user);

        return Consent::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->select(['id', 'user_id', 'client_id', 'scopes', 'granted_at'])
            // The owner decides too whether an app works: see OAuthClient::usable().
            ->with(['client:id,name,logo_path,app_type,redirect_uris,verified_at,status,revoked,owner_type,owner_id', 'client.owner' => fn (MorphTo $owner) => $owner->select(['id', 'suspended_at'])])
            ->orderByDesc('granted_at')->orderByDesc('id')->paginate(12);
    }
}
