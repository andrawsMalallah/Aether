<?php

namespace App\Http\Requests\Auth;

use App\Enums\SetupStep;
use App\Http\Requests\Account\ChangeEmailRequest;

/** The same rules as in settings, for an account that is locked until its address is verified. */
class CorrectEmailRequest extends ChangeEmailRequest
{
    protected $redirectRoute = 'verification.notice';

    public function authorize(): bool
    {
        return parent::authorize() && $this->user()?->nextSetupStep() === SetupStep::VerifyEmail;
    }
}
