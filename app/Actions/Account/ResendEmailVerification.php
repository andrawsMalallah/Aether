<?php

namespace App\Actions\Account;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ResendEmailVerification
{
    public function __construct(private RequestEmailChange $requestEmailChange) {}

    /** Runs under the person's lock, which SerializeAccountIdentityChanges holds for this request. */
    public function handle(User $user): void
    {
        if ($user->pending_email !== null) {
            $pendingEmail = $user->pending_email;
            DB::transaction(fn () => $this->requestEmailChange->sendLink($user, $pendingEmail));
        } else {
            $user->sendEmailVerificationNotification();
        }
    }
}
