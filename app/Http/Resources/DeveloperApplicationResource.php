<?php

namespace App\Http\Resources;

use App\Models\OAuthClient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OAuthClient */
class DeveloperApplicationResource extends JsonResource
{
    /** @return array{id: string, name: string, logo_url: string|null, type: string, status: string} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'logo_url' => $this->logoUrl(),
            // Fixed keys. The pages turn them into words with utils/applicationWords.js.
            'type' => $this->app_type->value,
            'status' => $this->revoked ? 'deleted' : $this->status->value,
        ];
    }
}
