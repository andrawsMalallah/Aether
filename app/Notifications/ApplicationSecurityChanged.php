<?php

namespace App\Notifications;

use App\Enums\ApplicationChange;
use App\Support\SuspendedAccount;
use Illuminate\Notifications\Messages\MailMessage;

class ApplicationSecurityChanged extends QueuedEmail
{
    public function __construct(
        public readonly ApplicationChange $change,
        public readonly string $applicationId,
        public readonly string $applicationName,
        public readonly string $changedAt,
    ) {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$button, $address] = $this->change->closesPage()
            ? ['Open My apps', route('developer.apps.index')]
            : ['Review your app', route('developer.apps.show', $this->applicationId)];
        $message = (new MailMessage)->subject($this->change->subject())
            ->line($this->change->description())
            ->line($this->chosenNames(['Application' => $this->applicationName]))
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
