<?php

namespace App\Http\Requests\Account;

use App\Http\Requests\Auth\EmailRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ChangeEmailRequest extends EmailRequest
{
    protected $redirectRoute = 'account.profile';

    public function authorize(): bool
    {
        return Gate::allows('update', $this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Only their own address is refused: the answer must not show whether someone else uses one.
            'email' => ['required', 'string', 'email:strict', 'max:255', Rule::notIn([strtolower($this->user()->email)])],
            'current_password' => ['required', 'string', 'current_password:web'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.not_in' => 'This is already your email address.'];
    }
}
