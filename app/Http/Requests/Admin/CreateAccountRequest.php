<?php

namespace App\Http\Requests\Admin;

use App\Actions\Admin\CreateAccount;
use App\Http\Requests\Auth\EmailRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateAccountRequest extends EmailRequest
{
    protected $redirectRoute = 'admin.users.create';

    public function authorize(): bool
    {
        return Gate::allows('administerAny', User::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Unlike on the public pages, a taken address is named: administrators see every account anyway.
            'email' => ['required', 'string', 'email:strict', 'max:255', Rule::unique(User::class)],
            'type' => ['required', 'string', Rule::in(['user', 'admin'])],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.unique' => CreateAccount::ADDRESS_TAKEN,
            'type.required' => 'Choose what this account is for.',
            'type.in' => 'Choose what this account is for.',
            'password.confirmed' => 'The two passwords do not match.',
        ];
    }
}
