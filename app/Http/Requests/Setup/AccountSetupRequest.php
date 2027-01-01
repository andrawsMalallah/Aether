<?php

namespace App\Http\Requests\Setup;

use App\Enums\SetupStep;
use App\Http\Requests\Auth\EmailRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Asks only for what this account has to change, always together with the current password. */
class AccountSetupRequest extends EmailRequest
{
    protected $redirectRoute = 'setup.account';

    public function authorize(): bool
    {
        return Gate::allows('update', $this->account()) && $this->account()->nextSetupStep() === SetupStep::Credentials;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password:web'],
            ...($this->account()->must_change_password ? [
                'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::defaults()],
            ] : []),
            // As in settings, an address that someone else uses is not refused here: that would show who has an account.
            ...($this->account()->must_change_email ? [
                'email' => ['required', 'string', 'email:strict', 'max:255', Rule::notIn([strtolower($this->account()->email)])],
            ] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'password.confirmed' => 'The two passwords do not match.',
            'password.different' => 'Choose a password that differs from the temporary one.',
            'email.not_in' => 'Enter your own address. This one is only temporary.',
        ];
    }

    private function account(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
