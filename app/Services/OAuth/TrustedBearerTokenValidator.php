<?php

namespace App\Services\OAuth;

use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationValidators\AuthorizationValidatorInterface;
use League\OAuth2\Server\AuthorizationValidators\BearerTokenValidator;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use Psr\Http\Message\ServerRequestInterface;

class TrustedBearerTokenValidator implements AuthorizationValidatorInterface
{
    public function __construct(private AccessTokenRepositoryInterface $repository, private OidcKeys $keys) {}

    public function validateAuthorization(ServerRequestInterface $request): ServerRequestInterface
    {
        // Tokens made before Aether named the key have no kid. Try only this bounded trusted ring;
        // every attempt retains League's time, signature and repository checks.
        foreach ($this->keys->publicKeys() as $pem) {
            $validator = new BearerTokenValidator($this->repository);
            $validator->setPublicKey(new CryptKey($pem, null, false));
            try {
                return $this->withInternalUserId($validator->validateAuthorization($request));
            } catch (OAuthServerException) {
                // Another trusted overlap key may have signed this token.
            }
        }

        throw OAuthServerException::accessDenied('Access token could not be verified');
    }

    /** The token names the user by public ID. Passport's guard and user info look users up by `users.id`. */
    private function withInternalUserId(ServerRequestInterface $request): ServerRequestInterface
    {
        $userId = Passport::token()->newQuery()->whereKey($request->getAttribute('oauth_access_token_id'))->value('user_id');

        // Machine tokens have no user and keep their client ID as the subject.
        return $userId === null ? $request : $request->withAttribute('oauth_user_id', (string) $userId);
    }
}
