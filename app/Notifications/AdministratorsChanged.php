<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Tells the other administrators, so that a stolen administrator session cannot add one unnoticed. */
class AdministratorsChanged extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly bool $added,
        public readonly string $name,
        public readonly string $changedBy,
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
        return (new MailMessage)
            ->subject($this->added ? 'Aether has a new administrator' : 'An Aether administrator was removed')
            ->line($this->added ? 'Someone can now open the administration of Aether.' : 'Someone can no longer open the administration of Aether.')
            // Escaped, in one HTML block on one line: see ApplicationApproved.
            ->line(new HtmlString('<p>Person: '.e(Str::squish($this->name)).'<br>Changed by: '.e(Str::squish($this->changedBy)).'</p>'))
            ->line('Time: '.$this->changedAt)
            ->action('See all administrators', route('admin.users.index', ['role' => 'admin']))
            ->line('If you did not expect this, ask the administrator who made the change.');
    }
}
