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

        // The record first: a leftover file is cleaned up weekly, a missing one shows a broken picture.
        $user->avatar_path = null;
        $user->save();
        PrivateStorage::disk()->delete($avatar);
    }
}
