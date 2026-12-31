<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ConfirmUserActionRequest extends FormRequest
{
    /** Which action is allowed for whom is decided by each action, once it has locked the account. */
    public function authorize(): bool
    {
        return Gate::allows('administer', $this->route('user'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['confirm' => ['accepted']];
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.users.show', $this->route('user'));
    }
}
