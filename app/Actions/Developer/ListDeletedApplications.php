<?php

namespace App\Actions\Developer;

use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class ListDeletedApplications
{
    /** @return LengthAwarePaginator<int, OAuthClient> the apps that can still be restored, also by an administrator only */
    public function handle(User $user): LengthAwarePaginator
    {
        Gate::authorize('viewAny', OAuthClient::class);

        return OAuthClient::query()
            ->where('owner_type', $user->getMorphClass())->where('owner_id', $user->getKey())
            ->where('revoked', true)->where('deleted_at', '>', now()->subDays(OAuthClient::DAYS_TO_RESTORE))
            // Without the logo, which is closed for a deleted app. The policy reads the last six.
            ->select(['id', 'name', 'app_type', 'status', 'revoked', 'owner_type', 'owner_id', 'secret', 'grant_types', 'deleted_at', 'deleted_by'])
            ->with('owner:id,deletion_requested_at,anonymized_at')
            ->orderByDesc('deleted_at')->orderBy('id')->paginate(12, pageName: 'deleted');
    }
}
