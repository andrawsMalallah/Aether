<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ConfirmApplicationActionRequest extends FormRequest
{
    /** Whether the action fits this app is decided by each action, once it has locked the app. */
    public function authorize(): bool
    {
        return Gate::allows('administer', $this->route('application'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['confirm' => ['accepted']];
    }

    protected function getRedirectUrl(): string
    {
        return route('admin.apps.show', $this->route('application'));
    }
}
