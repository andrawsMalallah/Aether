<?php

namespace App\Notifications;

use App\Enums\AdministratorChange;
use Illuminate\Notifications\Messages\MailMessage;

/** Tells every administrator what one of them did to an administrator. */
class AdministratorsChanged extends QueuedEmail
{
    public function __construct(
        public readonly AdministratorChange $change,
        public readonly string $name,
        public readonly string $changedBy,
        public readonly string $changedAt,
    ) {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->change->subject())
            ->line($this->change->description())
            ->line($this->chosenNames(['Administrator' => $this->name, 'Changed by' => $this->changedBy]))
            ->line('Time: '.$this->changedAt)
            ->action('See all administrators', route('admin.users.index', ['role' => 'admin']))
            ->line('If you did not expect this, ask the administrator who made the change. If it says that you made it and you did not, change your password at once.');
    }
}
