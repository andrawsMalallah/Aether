<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Rules in these requests use `email:strict`. The plain `email` rule accepts quoted addresses such as
 * "<someone@other.example>"@corp.example, which a mail library can deliver to other.example.
 */
abstract class EmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }
}
