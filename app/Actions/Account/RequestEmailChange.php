<?php

namespace App\Actions\Account;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\EmailChangeRequested;
use App\Notifications\VerifyChangedEmail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** The account is locked from here until the new address is verified or the change is cancelled. */
class RequestEmailChange
{
    public function handle(User $user, string $email): void
    {
        DB::transaction(function () use ($user, $email): void {
            AuditLog::create(['user_id' => $user->id, 'event' => OAuthAuditEvent::EmailChangeRequested]);
            $this->sendLink($user, $email);
            // Not left to the queue: by then the account may already have the new address, verified.
            if ($user->hasVerifiedEmail()) {
                $user->notify(new EmailChangeRequested($email));
            }
        });
    }

    /** Starts the hour in which the link works, also for a change that was already waiting. */
    public function sendLink(User $user, string $email): void
    {
        $requestedAt = CarbonImmutable::now();
        $user->forceFill(['pending_email' => $email, 'pending_email_requested_at' => $requestedAt])->save();
        // An address another account uses gets no link. The person sees the same answer either way,
        // so nobody can use this form to check who has an account.
        if (! User::where('email', $email)->exists()) {
            Notification::route('mail', $email)->notify(new VerifyChangedEmail($user->id, $email, $requestedAt->addHour()));
        }
    }
}
