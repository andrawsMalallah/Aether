<?php

namespace App\Http\Requests\OAuth;

class LogoutRequest extends OAuthRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id_token_hint' => ['sometimes', 'string', 'max:8192'],
            'client_id' => ['sometimes', 'string', 'uuid'],
            'post_logout_redirect_uri' => ['sometimes', 'string', 'max:2048'],
            'state' => ['sometimes', 'string', 'max:1024'],
        ];
    }
}
