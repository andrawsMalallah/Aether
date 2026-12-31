<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class ApplicationApproved extends QueuedEmail
{
    /** @param list<string> $permissions */
    public function __construct(
        public readonly string $applicationName,
        public readonly array $permissions,
        public readonly string $approvedAt,
    ) {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('You approved an application in Aether')
            ->line('You allowed an application to use your Aether account.')
            ->line($this->chosenNames(['Application' => $this->applicationName]))
            ->line('Permissions approved:');

        foreach ($this->permissions as $permission) {
            $message->line($permission);
        }

        return $message->line('Time: '.$this->approvedAt)
            ->action('Review connected apps', route('account.connected-apps.index'))
            ->line('If this was not you, disconnect the application and review your account security.');
    }
}
