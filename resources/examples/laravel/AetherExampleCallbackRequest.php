<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AetherExampleCallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'state' => ['required', 'string', 'max:256'],
            'code' => ['required_without:error', 'string', 'max:8192'],
            'error' => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        $this->session()->forget(['state', 'code_verifier', 'openidconnect_nonce', 'aether_attempt_expires']);
        throw new HttpResponseException(
            redirect('/aether-example')->withErrors(['login' => 'Sign-in was not completed. Please try again.'])
        );
    }
}
