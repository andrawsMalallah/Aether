<?php

namespace App\Http\Requests\Admin;

class VerifyApplicationRequest extends ConfirmApplicationActionRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(), 'seen' => ['required', 'string', 'max:64']];
    }
}
