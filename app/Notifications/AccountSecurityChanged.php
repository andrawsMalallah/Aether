<?php

namespace App\Notifications;

use App\Enums\AccountChange;
use App\Support\SuspendedAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountSecurityChanged extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AccountChange $change, public readonly string $changedAt)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject($this->change->subject())
            ->line($this->change->description())
            ->line('Time: '.$this->changedAt);
        if ($this->change->byAdministrator()) {
            return $message->line(SuspendedAccount::contact('Questions? Contact the Aether operator'));
        }
        $message->line('If this was you, there is nothing to do.');

        // The old address can no longer reset the password, so only the operator can help there.
        if ($this->change === AccountChange::EmailChanged) {
            return $message->line(SuspendedAccount::contact('If this was not you, contact the Aether operator right away'));
        }

        return $message->action('Review account security', route('account.security'))
            ->line('If this was not you, reset your password right away: choose “Forgot password?” on the sign-in page.');
    }
}
