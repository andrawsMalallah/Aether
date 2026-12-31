<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class EmailChangeRequested extends QueuedEmail
{
    public function __construct(public readonly string $newEmail)
    {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Aether email change was requested')
            ->line('A request was made to change your email address to '.$this->newEmail.'.')
            ->line('Your current address stays active until the new address is confirmed.')
            ->line('If you did not request this change, reset your password.');
    }
}
