<?php

namespace App\Http\Resources;

use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OAuthClient */
class AdminApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...(new DeveloperApplicationDetailResource($this->resource))->resolve($request),
            'api' => $this->introspection_client_ids !== null,
            'owner' => $this->owner instanceof User ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null,
        ];
    }
}
