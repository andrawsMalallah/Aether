<?php

namespace App\Actions\Account;

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Services\RevokeAccountAccess;
use App\Services\SignOutOtherSessions;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ChangePassword
{
    public function __construct(private SignOutOtherSessions $signOut, private RevokeAccountAccess $access) {}

    /** Runs under the person's lock, which SerializeAccountIdentityChanges holds for this request. */
    public function handle(User $user, string $password, string $sessionId, bool $disconnectApps): void
    {
        DB::transaction(function () use ($user, $password, $sessionId, $disconnectApps): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'pending_email' => null,
                'pending_email_requested_at' => null,
            ])->save();
            $this->signOut->handle($user, $sessionId);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            // In case someone who knew the old password connected an app with it.
            if ($disconnectApps) {
                $this->access->disconnectApps($user);
            }
            AuditLog::create(['user_id' => $user->id, 'event' => OAuthAuditEvent::PasswordChanged]);
            $change = $disconnectApps ? AccountChange::PasswordChangedAppsDisconnected : AccountChange::PasswordChanged;
            $user->notify(new AccountSecurityChanged($change, FriendlyDate::inUtc(now())));
        });
    }
}
