<?php

namespace App\Support;

use App\Models\OAuthClient;
use App\Models\User;

final class ApplicationLimit
{
    /** The highest number of apps this person may have, or null while they can still register another one. */
    public static function reachedBy(User $user): ?int
    {
        $limit = (int) config('oauth.apps_per_person');
        if ($user->canAccessAdministration()) {
            return null;
        }
        $applications = OAuthClient::query()->where('owner_type', $user->getMorphClass())->where('owner_id', $user->getKey())->where('revoked', false)->count();

        return $applications >= $limit ? $limit : null;
    }
}
