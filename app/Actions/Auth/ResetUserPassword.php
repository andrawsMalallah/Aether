<?php

namespace App\Actions\Auth;

use App\Enums\AccountChange;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Services\RevokeAccountAccess;
use App\Support\FriendlyDate;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class ResetUserPassword
{
    public function __construct(private RevokeAccountAccess $access) {}

    /** @param array{email: string, token: string, password: string, password_confirmation: string} $attributes */
    public function handle(array $attributes): string
    {
        // The account change, consumed broker link and audit record succeed together.
        return DB::transaction(fn (): string => Password::broker()->reset([...$attributes, 'finished' => User::mayResetPassword(...)], function (User $user, string $password): void {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            // An account waiting for deletion must be able to get back in to cancel it.
            abort_unless($user->accountAvailable() || $user->deletionCancellable(), 403);
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
                'pending_email' => null,
                'pending_email_requested_at' => null,
            ])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            // Whoever knew the old password may have connected an app of their own.
            $this->access->disconnectApps($user);
            event(new PasswordReset($user));
            $user->notify(new AccountSecurityChanged(AccountChange::PasswordReset, FriendlyDate::inUtc(now())));
        }));
    }
}
