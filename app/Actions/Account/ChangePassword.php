<?php

namespace App\Actions\Account;

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Services\SignOutOtherSessions;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ChangePassword
{
    public function __construct(private SignOutOtherSessions $signOut) {}

    public function handle(User $user, string $password, string $sessionId): void
    {
        DB::transaction(function () use ($user, $password, $sessionId): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'pending_email' => null,
                'pending_email_requested_at' => null,
            ])->save();
            $this->signOut->handle($user, $sessionId);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            AuditLog::create(['user_id' => $user->id, 'event' => OAuthAuditEvent::PasswordChanged]);
            $user->notify(new AccountSecurityChanged(AccountChange::PasswordChanged, FriendlyDate::inUtc(now())));
        });
    }
}
