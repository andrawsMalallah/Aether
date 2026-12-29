<?php

namespace App\Http\Resources;

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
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
            'logo_url' => $this->logo_path
                // The version changes with the logo; otherwise the browser would keep showing the old one.
                ? route('passport.client.logo', ['client' => $this->id, 'version' => hash('xxh32', $this->logo_path)]) : null,
            'type' => match ($this->app_type) {
                OAuthAppType::Web => 'Web app',
                OAuthAppType::Spa => 'Browser app',
                OAuthAppType::Mobile => 'Mobile app',
                OAuthAppType::Machine => 'Machine client',
            },
            'status' => $this->revoked ? 'Revoked' : match ($this->status) {
                OAuthClientStatus::Testing => 'Testing',
                OAuthClientStatus::Live => 'Live',
                OAuthClientStatus::Suspended => 'Suspended',
            },
        ];
    }
}
