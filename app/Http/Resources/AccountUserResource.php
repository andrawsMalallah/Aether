<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The only account fields a page may receive.
 *
 * @mixin User
 */
class AccountUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'pending_email' => $this->pending_email,
            // The version changes with the photo; otherwise the browser would keep showing the old one.
            'avatar_url' => $this->avatar_path ? route('account.avatar', ['version' => hash('xxh32', $this->avatar_path)]) : null,
            'two_factor_enabled' => $this->hasEnabledTwoFactorAuthentication(),
        ];
    }
}
