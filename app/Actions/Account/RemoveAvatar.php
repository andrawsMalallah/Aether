<?php

namespace App\Actions\Account;

use App\Models\User;
use App\Services\PrivateStorage;

class RemoveAvatar
{
    public function handle(User $user): void
    {
        $avatar = $user->avatar_path;
        if ($avatar === null) {
            return;
        }

        // The account first: a file that stays behind is cleaned up weekly, but a missing one would show a broken picture.
        $user->avatar_path = null;
        $user->save();
        PrivateStorage::disk()->delete($avatar);
    }
}
