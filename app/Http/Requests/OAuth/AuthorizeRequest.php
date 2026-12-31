<?php

namespace App\Http\Requests\OAuth;

use App\Models\OAuthClient;
use App\Services\OAuth\ReadToken;
use App\Support\ReturnAddress;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

class AuthorizeRequest extends OAuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'string', 'uuid'],
            'response_type' => ['required', 'string', 'in:code'],
            'redirect_uri' => ['required', 'string', 'max:2048'],
            'scope' => ['sometimes', 'string', 'max:500'],
            'state' => ['sometimes', 'string', 'max:1024'],
            'nonce' => ['sometimes', 'string', 'min:1', 'max:1024'],
            'max_age' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
            'id_token_hint' => ['sometimes', 'string', 'max:8192', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && app(ReadToken::class)->identity($value) === null) {
                    $fail('This is not an ID token from Aether.');
                }
            }],
            // Accepted but not used. OpenID Connect wants no error for either: Aether has one way to
            // sign in, and gives the details that the scopes ask for.
            'acr_values' => ['sometimes', 'string', 'max:1024'],
            'claims' => ['sometimes', 'string', 'max:8192'],
            // Both could change the whole request, so ignoring them would answer something the app did not ask.
            'request' => ['prohibited'],
            'request_uri' => ['prohibited'],
            'response_mode' => ['sometimes', 'string', 'in:query'],
            'prompt' => ['sometimes', 'string', 'regex:/^(none|(login|consent|select_account)( (login|consent|select_account))*)$/D'],
            'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/D'],
            'code_challenge_method' => ['required', 'string', 'in:S256'],
        ];
    }

    /** The app can only explain a problem to its people when it hears about it, so it gets the error. */
    protected function failedValidation(Validator $validator): never
    {
        $returnAddress = $this->registeredReturnAddress();
        if ($returnAddress === null || $this->expectsJson()) {
            parent::failedValidation($validator);
        }

        $failed = $validator->failed();
        $error = match (true) {
            isset($failed['request']) => 'request_not_supported',
            isset($failed['request_uri']) => 'request_uri_not_supported',
            isset($failed['response_type']['In']) => 'unsupported_response_type',
            default => 'invalid_request',
        };

        throw new HttpResponseException(redirect()->away(ReturnAddress::with($returnAddress, [
            'error' => $error,
            // Only names from the rules above, never anything the sender wrote.
            'error_description' => 'Missing, wrong or unsupported: '.implode(', ', array_keys($failed)).'.',
            'state' => isset($failed['state']) ? null : ($this->validationData()['state'] ?? null),
        ])));
    }

    /** Null unless the address belongs to an app that works. Anything else would send people wherever a link says. */
    private function registeredReturnAddress(): ?string
    {
        ['client_id' => $clientId, 'redirect_uri' => $address] = $this->validationData() + ['client_id' => null, 'redirect_uri' => null];
        if (! is_string($clientId) || ! Str::isUuid($clientId) || ! is_string($address)) {
            return null;
        }
        $client = OAuthClient::query()->find($clientId);

        return $client?->usable() && $client->acceptsReturnAddress($address) ? $address : null;
    }
}
