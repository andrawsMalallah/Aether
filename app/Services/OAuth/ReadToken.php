<?php

namespace App\Services\OAuth;

use Exception;
use Illuminate\Contracts\Encryption\Encrypter;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Validator;
use League\OAuth2\Server\CryptTrait;

class ReadToken
{
    use CryptTrait;

    public function __construct(Encrypter $encrypter)
    {
        $this->setEncryptionKey(Passport::tokenEncryptionKey($encrypter));
    }

    /** @return array{refresh_token_id: string, client_id: string}|null */
    public function refresh(string $token): ?array
    {
        try {
            $payload = json_decode($this->decrypt($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (Exception) {
            return null;
        }

        return is_array($payload) && is_string($payload['refresh_token_id'] ?? null) && is_string($payload['client_id'] ?? null)
            ? ['refresh_token_id' => $payload['refresh_token_id'], 'client_id' => $payload['client_id']] : null;
    }

    public function access(string $token): ?string
    {
        $identifier = $this->signedByAether($token)?->claims()->get('jti');

        return is_string($identifier) ? $identifier : null;
    }

    /**
     * Who an ID token was about, and for which app. It only says whom an app means and opens nothing,
     * so an old one is as good as a new one.
     *
     * @return array{client_id: string, user_id: string}|null
     */
    public function identity(string $token): ?array
    {
        $claims = $this->signedByAether($token)?->claims();
        // Access tokens are signed with the same key, but name no issuer.
        if ($claims?->get('iss') !== app(OidcMetadata::class)->issuer()) {
            return null;
        }
        $clientId = $claims->get('aud')[0] ?? null;
        $userId = $claims->get('sub');

        return is_string($clientId) && is_string($userId) ? ['client_id' => $clientId, 'user_id' => $userId] : null;
    }

    private function signedByAether(string $token): ?UnencryptedToken
    {
        $keys = app(OidcKeys::class)->publicKeys();
        try {
            $parsed = (new Parser(new JoseEncoder))->parse($token);
            if (! $parsed instanceof UnencryptedToken) {
                return null;
            }
            foreach ($keys as $pem) {
                if ((new Validator)->validate($parsed, new SignedWith(new Sha256, InMemory::plainText($pem)))) {
                    return $parsed;
                }
            }

            return null;
        } catch (Exception) {
            return null;
        }
    }
}
