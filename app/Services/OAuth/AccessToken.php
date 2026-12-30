<?php

namespace App\Services\OAuth;

use App\Models\User;
use Laravel\Passport\Bridge\AccessToken as PassportAccessToken;
use League\OAuth2\Server\Entities\Traits\AccessTokenTrait;
use RuntimeException;

/** Writes the user's public ID into the token, because apps can read what is inside it. */
class AccessToken extends PassportAccessToken
{
    // Used again here because the parent's copy calls its own private getSubjectIdentifier().
    use AccessTokenTrait;

    /** @return non-empty-string */
    private function getSubjectIdentifier(): string
    {
        $userId = $this->getUserIdentifier();
        if ($userId === null) {
            return $this->getClient()->getIdentifier();
        }
        $publicId = User::query()->whereKey($userId)->value('public_id');
        if (! is_string($publicId) || $publicId === '') {
            throw new RuntimeException('The access token owner is unavailable.');
        }

        return $publicId;
    }
}
