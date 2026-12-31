<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Ends every session of the account except the current one, and every "Keep me signed in". */
class SignOutOtherSessions
{
    // Call inside the transaction that makes the change the other sessions must not survive.
    public function handle(User $user, string $currentSessionId): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $currentSessionId)->delete();
    }
}
