<?php

namespace App\Http\Resources;

use App\Models\Consent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin Consent */
class ConnectedAppResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $permissions = [];
        foreach ($this->scopes as $scope) {
            $permissions[] = config('oauth.scopes.'.$scope, $scope);
        }

        return [
            'id' => $this->id,
            'name' => $this->client->publicName(),
            // Not for an app this person cannot use now: Aether would refuse to send its logo.
            'logo_url' => Gate::allows('viewLogo', $this->client) ? $this->client->publicLogoUrl() : null,
            'unavailable' => ! $this->client->usable(),
            'permissions' => $permissions,
            'granted_at' => $this->granted_at->toIso8601String(),
        ];
    }
}
