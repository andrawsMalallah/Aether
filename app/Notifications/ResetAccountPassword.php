<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class ResetAccountPassword extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(string $token, public readonly bool $requiredByAdministrator = false)
    {
        parent::__construct($token);
        $this->afterCommit();
    }

    /** @param  string  $url */
    protected function buildMailMessage($url): MailMessage
    {
        if (! $this->requiredByAdministrator) {
            return parent::buildMailMessage($url);
        }

        return (new MailMessage)->subject('Choose a new Aether password')
            ->line('An administrator of Aether asks you to choose a new password. Your old password no longer works. You were signed out everywhere, and your apps were disconnected.')
            ->action('Choose a new password', $url)
            ->line('This link works for '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes. After that, choose “Forgot password?” on the sign-in page to get a new one.');
    }
}
