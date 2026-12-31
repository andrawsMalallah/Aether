<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateProfileRequest extends FormRequest
{
    // Avatar requests can replace the session's previous URL.
    protected $redirectRoute = 'account.profile';

    public function authorize(): bool
    {
        return Gate::allows('update', $this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'avatar.uploaded' => 'Your photo could not be uploaded. Try again, or choose a smaller picture.',
            'avatar.image' => 'Choose a JPG, PNG or WebP picture.',
            'avatar.mimes' => 'Choose a JPG, PNG or WebP picture.',
            'avatar.max' => 'Your photo must be 2 MB or smaller.',
        ];
    }
}
