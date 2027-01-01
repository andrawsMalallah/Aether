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
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class ConfirmTwoFactorReplacement
{
    public function __construct(
        private readonly TwoFactorAuthenticationProvider $provider,
        private readonly EnableTwoFactorAuthentication $enable,
        private readonly SignOutOtherSessions $signOut,
    ) {}

    public function handle(User $user, string $code, string $currentSessionId): bool
    {
        $secret = $user->two_factor_replacement_secret;
        if ($secret === null || ! $this->provider->verify(Fortify::currentEncrypter()->decrypt($secret), $code)) {
            return false;
        }

        DB::transaction(function () use ($user, $secret, $currentSessionId): void {
            // Fortify makes the new recovery codes here; its own new secret gives way to the one on the phone.
            ($this->enable)($user, true);
            $user->forceFill(['two_factor_secret' => $secret, 'two_factor_replacement_secret' => null, 'two_factor_confirmed_at' => now()])->save();
            $this->signOut->handle($user, $currentSessionId);
            AuditLog::create(['user_id' => $user->id, 'event' => OAuthAuditEvent::TwoFactorReplaced]);
            $user->notify(new AccountSecurityChanged(AccountChange::TwoFactorReplaced, FriendlyDate::inUtc(now())));
        });

        return true;
    }
}
