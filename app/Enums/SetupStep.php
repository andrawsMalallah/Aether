<?php

namespace App\Enums;

/** What an account has to do before Aether opens for it. User::nextSetupStep() decides which one. */
enum SetupStep: string
{
    case Credentials = 'credentials';
    case VerifyEmail = 'verify_email';
    case TwoFactor = 'two_factor';

    /** The name of the route with the page for this step. */
    public function route(): string
    {
        return match ($this) {
            self::Credentials => 'setup.account',
            self::VerifyEmail => 'verification.notice',
            self::TwoFactor => 'setup.two-factor',
        };
    }
}
