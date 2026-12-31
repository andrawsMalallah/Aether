<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class AdminUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            // The version changes with the photo, so a replaced one is fetched again. The path itself stays private.
            'avatar_url' => $this->avatar_path ? route('admin.users.avatar', ['user' => $this->id, 'version' => hash('xxh32', $this->avatar_path)]) : null,
            'verified' => $this->email_verified_at !== null,
            'suspended' => $this->suspended_at !== null,
            'roles' => array_values(array_filter([$this->is_admin ? 'Administrator' : null, $this->is_developer ? 'Developer' : null])) ?: ['User'],
            'joined_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
