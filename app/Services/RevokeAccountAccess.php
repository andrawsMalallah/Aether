<?php

namespace App\Services;

use App\Models\Consent;
use App\Models\User;
use App\Services\OAuth\RevokeCredentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RevokeAccountAccess
{
    public function __construct(private AccountSessionStore $sessions, private RevokeCredentials $credentials) {}

    // The caller holds the user lock. Interactive issuance takes it before credential locks.
    public function handle(User $user): void
    {
        $this->signOut($user);
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $this->disconnectApps($user);
    }

    /** Ends every session and every "Keep me signed in". The caller holds the user lock. */
    public function signOut(User $user): void
    {
        $this->sessions->forUser($user)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /** Withdraws every approval, with all codes and tokens. The caller holds the user lock. */
    public function disconnectApps(User $user): void
    {
        $this->credentials->forUser($user);
        Consent::where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
