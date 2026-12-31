<?php

namespace App\Models;

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Client;
use Laravel\Passport\Scope;

/**
 * @property string|null $secret
 * @property list<string> $redirect_uris
 * @property list<string> $grant_types
 * @property list<string>|null $allowed_scopes
 * @property list<string>|null $introspection_client_ids
 */
class OAuthClient extends Client
{
    // Trust and lifecycle flags are assigned only by privileged application actions.
    /** @var list<string> */
    protected $fillable = ['name', 'redirect_uris', 'logo_path', 'homepage_url'];

    /** @var array<string, string> */
    protected $casts = [
        'grant_types' => 'array',
        'redirect_uris' => 'array',
        'revoked' => 'bool',
        'first_party' => 'bool',
        'allowed_scopes' => 'array',
        'introspection_client_ids' => 'array',
        'status' => OAuthClientStatus::class,
        'app_type' => OAuthAppType::class,
    ];

    public function firstParty(): bool
    {
        return $this->first_party;
    }

    /**
     * People are not asked before they sign in to a first-party app, so its answers must reach that app only.
     * Any program on someone's computer can listen on a localhost address, which is why only https counts.
     */
    public function canBeFirstParty(): bool
    {
        return ! $this->revoked && $this->status === OAuthClientStatus::Live && $this->app_type !== OAuthAppType::Machine
            && $this->redirect_uris !== []
            && collect($this->redirect_uris)->every(fn (string $address): bool => str_starts_with(strtolower($address), 'https://'));
    }

    /** @param Scope[] $scopes */
    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return $this->firstParty();
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->allowed_scopes ?? [], true);
    }

    public function acceptsUser(User $user): bool
    {
        return ! $this->revoked && ! $this->ownerSuspended() && $user->accountAvailable() && $user->hasVerifiedEmail() && match ($this->status) {
            OAuthClientStatus::Live => true,
            OAuthClientStatus::Testing => $this->owner_type === $user->getMorphClass()
                && (string) $this->owner_id === (string) $user->getKey(),
            default => false,
        };
    }

    public function available(): bool
    {
        return ! $this->revoked && in_array($this->status, [OAuthClientStatus::Testing, OAuthClientStatus::Live], true);
    }

    /** Whether the app works right now. available() is only its own state, which stays as it is while the owner is suspended. */
    public function usable(): bool
    {
        return $this->available() && ! $this->ownerSuspended();
    }

    public function ownerSuspended(): bool
    {
        return $this->owner instanceof User && $this->owner->suspended_at !== null;
    }

    public function supportsDeveloperManagement(): bool
    {
        return match ($this->app_type) {
            OAuthAppType::Web => $this->confidential(),
            OAuthAppType::Machine => $this->confidential() && $this->grant_types === ['client_credentials'],
            OAuthAppType::Spa, OAuthAppType::Mobile => ! $this->confidential(),
        };
    }
}
