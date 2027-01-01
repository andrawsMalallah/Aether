<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Hands an account that someone else made to its person: a password of their own, then an address they can prove. */
class FinishFirstSignIn
{
    public function __construct(private ChangePassword $changePassword, private RequestEmailChange $requestEmailChange) {}

    /** Runs under the person's lock, which SerializeAccountIdentityChanges holds for this request. */
    public function handle(User $user, ?string $password, ?string $email, string $sessionId): void
    {
        DB::transaction(function () use ($user, $password, $email, $sessionId): void {
            if ($password !== null) {
                $this->changePassword->handle($user, $password, $sessionId, disconnectApps: false);
                $user->forceFill(['must_change_password' => false])->save();
            }
            if ($email !== null) {
                $this->requestEmailChange->handle($user, $email);
            } elseif (! $user->hasVerifiedEmail()) {
                // Only now: before this, nobody had shown that they want this account.
                $user->sendEmailVerificationNotification();
            }
        });
    }
}
