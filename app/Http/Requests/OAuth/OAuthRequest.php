<?php

namespace App\Http\Requests\OAuth;

use App\Http\Resources\OAuthErrorResource;
use App\Http\Responses\ErrorPage;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class OAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Protocol client authentication and the resource Policy run after shape validation.
        return true;
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        // OAuth treats a value that is sent empty as not sent. Laravel has already turned those into null.
        return array_filter($this->isMethod('GET') ? $this->query->all() : $this->request->all(), fn (mixed $value): bool => $value !== null);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // An app proves who it is in one way only. Next to Basic, the form may repeat the client ID but not the secret.
            $basicClientId = $this->isMethod('GET') ? null : $this->getUser();
            if ($basicClientId !== null && ($this->request->has('client_secret')
                || ($this->request->has('client_id') && $this->request->all()['client_id'] !== $basicClientId))) {
                $validator->errors()->add('client_id', 'Use one client authentication method.');
            }
        });
    }

    protected function failedValidation(Validator $validator): never
    {
        // Never flash protocol credentials or echo attacker-supplied parameters.
        throw new HttpResponseException($this->isMethod('GET') && ! $this->expectsJson()
            ? ErrorPage::forAppSignIn($this, 400)
            : (new OAuthErrorResource($this->errorCode($validator)))->response()->setStatusCode(400));
    }

    protected function errorCode(Validator $validator): string
    {
        return 'invalid_request';
    }
}
