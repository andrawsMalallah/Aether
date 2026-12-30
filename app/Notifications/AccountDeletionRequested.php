<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\FriendlyDate;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountDeletionRequested extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $dueAt)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable instanceof User && $notifiable->deletionCancellable()
            && $notifiable->deletion_due_at?->toISOString() === $this->dueAt;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your Aether account is scheduled for deletion')
            ->line('Your Aether account is closed. You are signed out everywhere, and connected apps have lost access.')
            ->line('We will erase your data on or after '.FriendlyDate::inUtc(CarbonImmutable::parse($this->dueAt)).'.')
            ->line('Changed your mind? Sign in before then and choose “Cancel account deletion”.')
            ->action('Review deletion', url('/security/delete-account/pending'))
            ->line('We keep a security history without your name or email. Other apps keep the data they already have.');
    }
}
