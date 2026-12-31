<?php

namespace App\Services\OAuth;

use App\Models\User;
use Laravel\Passport\Bridge\AccessToken as PassportAccessToken;
use Lcobucci\JWT\Token;
use League\OAuth2\Server\Entities\Traits\AccessTokenTrait;
use RuntimeException;

/** Writes the user's public ID into the token, because apps can read what is inside it, and names the signing key. */
class AccessToken extends PassportAccessToken
{
    // Used again here because the parent's copy calls its own private methods.
    use AccessTokenTrait;

    /** The library's token, plus the name of the key that signed it, so an API knows which public key to use. */
    private function convertToJWT(): Token
    {
        $this->initJwtConfiguration();
        $now = now()->toDateTimeImmutable();

        return $this->jwtConfiguration->builder()
            ->withHeader('kid', app(OidcKeys::class)->jwk()['kid'])
            ->permittedFor($this->getClient()->getIdentifier())
            ->identifiedBy($this->getIdentifier())
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->expiresAt($this->getExpiryDateTime())
            ->relatedTo($this->getSubjectIdentifier())
            ->withClaim('scopes', $this->getScopes())
            ->getToken($this->jwtConfiguration->signer(), $this->jwtConfiguration->signingKey());
    }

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
