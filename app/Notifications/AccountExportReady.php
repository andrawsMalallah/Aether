<?php

namespace App\Notifications;

use App\Enums\AccountExportStatus;
use App\Models\AccountExport;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class AccountExportReady extends QueuedEmail
{
    public function __construct(public readonly string $exportId)
    {
        parent::__construct();
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return parent::shouldSend($notifiable, $channel) && $notifiable instanceof User && $notifiable->accountAvailable()
            && AccountExport::whereKey($this->exportId)->where('user_id', $notifiable->id)
                ->whereIn('status', [AccountExportStatus::Ready, AccountExportStatus::ReadyToNotify])->where('expires_at', '>', now())->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your Aether account export is ready')
            ->line('Your Aether data is ready. You have 24 hours to download it.')
            ->line('Sign in and confirm your password to download it.')
            ->action('Review account exports', route('account.export.index'))
            ->line('Keep the file private. If you did not ask for it, change your password.');
    }
}
