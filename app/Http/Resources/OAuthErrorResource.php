<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property string $resource the OAuth error code */
class OAuthErrorResource extends JsonResource
{
    // OAuth protocol bodies cannot have Laravel's normal data envelope.
    public static $wrap = null;

    /** @return array<string, string> */
    public function toArray(Request $request): array
    {
        return ['error' => $this->resource, 'error_description' => match ($this->resource) {
            'unsupported_grant_type' => 'This grant type is not supported.',
            default => 'The request is invalid.',
        }];
    }
}
