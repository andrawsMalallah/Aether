<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RemoveAvatarRequest extends FormRequest
{
    // Avatar requests can replace the session's previous URL.
    protected $redirectRoute = 'account.profile';

    public function authorize(): bool
    {
        return Gate::allows('update', $this->user());
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['confirm' => ['accepted']];
    }
}
