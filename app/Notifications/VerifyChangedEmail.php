<?php

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

class VerifyChangedEmail extends QueuedEmail
{
    public function __construct(
        public readonly int $userId,
        public readonly string $email,
        public readonly CarbonImmutable $expiresAt,
    ) {
        parent::__construct();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute('account.email.verify', $this->expiresAt, [
            'user' => $this->userId,
            'hash' => sha1($this->email),
        ]);

        return (new MailMessage)
            ->subject('Confirm your new Aether email address')
            ->line('Sign in with your current email address, then confirm this change.')
            ->action('Confirm email address', $url)
            ->line('This link expires in 60 minutes. Until then you sign in with your current address, and your account stays closed.');
    }
}
