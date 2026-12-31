<?php

namespace App\Notifications;

use App\Enums\ApplicationChange;
use App\Support\SuspendedAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class ApplicationSecurityChanged extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ApplicationChange $change,
        public readonly string $applicationId,
        public readonly string $applicationName,
        public readonly string $changedAt,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$button, $address] = $this->change->closesPage()
            ? ['Open My apps', route('developer.apps.index')]
            : ['Review your app', route('developer.apps.show', $this->applicationId)];
        $message = (new MailMessage)->subject($this->change->subject())
            ->line($this->change->description())
            // Escaped, in one HTML block on one line: see ApplicationApproved.
            ->line(new HtmlString('<p>Application: '.e(Str::squish($this->applicationName)).'</p>'))
            ->line('Time: '.$this->changedAt);
        if ($this->change->byAdministrator()) {
            return $message->action($button, $address)
                ->line(SuspendedAccount::contact('Questions? Contact the Aether operator'));
        }

        return $message->line('If this was you, there is nothing to do.')
            ->action($button, $address)
            ->line('If this was not you, reset your Aether password right away, then check your apps.');
    }
}
