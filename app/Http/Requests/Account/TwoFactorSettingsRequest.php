<?php

namespace App\Http\Requests\Account;

use App\Enums\SetupStep;
use Illuminate\Foundation\Http\FormRequest;

class TwoFactorSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = match (true) {
            $this->routeIs('account.two-factor.disable') => 'disableTwoFactor',
            $this->routeIs('account.two-factor.replace', 'account.two-factor.replace.*') => 'replaceTwoFactor',
            default => 'update',
        };

        return $this->user()?->can($ability, $this->user()) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->routeIs('account.two-factor.confirm', 'account.two-factor.replace.confirm')
            ? ['code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']]
            : [];
    }

    /** The page that holds the form: an administrator without two-factor has one of their own. */
    public function page(): string
    {
        return route($this->user()?->nextSetupStep() === SetupStep::TwoFactor ? 'setup.two-factor' : 'account.security');
    }

    protected function getRedirectUrl(): string
    {
        return $this->page();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => 'Enter the six-digit code.',
            'code.string' => 'Enter the six-digit code.',
            'code.regex' => 'Enter the six-digit code.',
        ];
    }
}
