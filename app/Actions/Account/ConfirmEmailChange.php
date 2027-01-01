<?php

namespace App\Actions\Account;

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Services\SignOutOtherSessions;
use App\Support\FriendlyDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ConfirmEmailChange
{
    public function __construct(private SignOutOtherSessions $signOut) {}

    public function handle(User $user, string $hash, string $sessionId): void
    {
        try {
            DB::transaction(function () use ($user, $hash, $sessionId): void {
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                // A replaced or expired request is answered like any other link that no longer works.
                throw_unless(
                    $lockedUser->pending_email !== null
                    && $lockedUser->pending_email_requested_at?->addHour()->isFuture()
                    && hash_equals(sha1($lockedUser->pending_email), $hash),
                    InvalidSignatureException::class,
                );
                if (User::where('email', $lockedUser->pending_email)->whereKeyNot($user->id)->exists()) {
                    throw ValidationException::withMessages(['email' => 'This address is no longer available. Request another email change.']);
                }
                $oldEmail = $lockedUser->email;
                $oldEmailProven = $lockedUser->hasVerifiedEmail();
                $lockedUser->forceFill([
                    'email' => $lockedUser->pending_email,
                    'email_verified_at' => now(),
                    'pending_email' => null,
                    'pending_email_requested_at' => null,
                    'must_change_email' => false,
                ])->save();
                AuditLog::create(['user_id' => $lockedUser->id, 'event' => OAuthAuditEvent::EmailVerified]);
                $this->signOut->handle($lockedUser, $sessionId);
                // Reset links belong to an address. Left behind, one would work for whoever registers it next.
                DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
                if ($oldEmailProven) {
                    Notification::route('mail', $oldEmail)->notify(new AccountSecurityChanged(AccountChange::EmailChanged, FriendlyDate::inUtc(now())));
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This address is no longer available. Request another email change.']);
        }
    }
}
