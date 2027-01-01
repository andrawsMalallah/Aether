<?php

namespace App\Http\Resources;

use App\Enums\OAuthAppType;
use App\Models\OAuthClient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OAuthClient */
class DeveloperApplicationDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...(new DeveloperApplicationResource($this->resource))->resolve($request),
            'confidential' => $this->confidential(),
            'machine' => $this->app_type === OAuthAppType::Machine,
            'mobile' => $this->app_type === OAuthAppType::Mobile,
            'verified' => $this->verified(),
            'address' => $this->webAddress(),
            'first_party' => $this->first_party,
            'homepage_url' => $this->homepage_url,
            'privacy_url' => $this->privacy_url,
            'redirect_uris' => $this->redirect_uris,
            'post_logout_redirect_uris' => $this->post_logout_redirect_uris ?? [],
            'scopes' => array_intersect_key(config('oauth.scopes'), array_flip($this->allowed_scopes ?? [])),
        ];
    }
}
