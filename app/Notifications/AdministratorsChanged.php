<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Tells the other administrators, so that a stolen administrator session cannot add one unnoticed. */
class AdministratorsChanged extends QueuedEmail
{
    public function __construct(
        public readonly bool $added,
        public readonly string $name,
        public readonly string $changedBy,
        public readonly string $changedAt,
    ) {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->added ? 'Aether has a new administrator' : 'An Aether administrator was removed')
            ->line($this->added ? 'Someone can now open the administration of Aether.' : 'Someone can no longer open the administration of Aether.')
            ->line($this->chosenNames(['Person' => $this->name, 'Changed by' => $this->changedBy]))
            ->line('Time: '.$this->changedAt)
            ->action('See all administrators', route('admin.users.index', ['role' => 'admin']))
            ->line('If you did not expect this, ask the administrator who made the change.');
    }
}
