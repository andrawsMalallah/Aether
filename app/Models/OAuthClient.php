<?php

namespace App\Models;

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Services\OAuth\BrowserAppOrigins;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Client;
use Laravel\Passport\Scope;

/**
 * @property string|null $secret
 * @property list<string> $redirect_uris
 * @property list<string> $grant_types
 * @property list<string>|null $allowed_scopes
 * @property list<string>|null $introspection_client_ids
 * @property string|null $previous_secret
 * @property CarbonInterface|null $previous_secret_expires_at
 * @property CarbonInterface|null $verified_at
 * @property CarbonInterface|null $deleted_at
 * @property int|null $deleted_by
 */
class OAuthClient extends Client
{
    /** After that the weekly cleanup removes the app. The pages and emails state this number too. */
    public const DAYS_TO_RESTORE = 30;

    // Trust and lifecycle flags are assigned only by privileged application actions.
    /** @var list<string> */
    protected $fillable = ['name', 'redirect_uris', 'logo_path', 'homepage_url'];

    /** @var list<string> */
    protected $hidden = ['secret', 'previous_secret'];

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
        'verified_at' => 'datetime',
        'previous_secret_expires_at' => 'datetime',
        'deleted_at' => 'datetime',
        'deleted_by' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => BrowserAppOrigins::forget());
        static::deleted(fn () => BrowserAppOrigins::forget());
    }

    /** Whether an administrator checked the name, logo and return addresses this app has now. */
    public function verified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * What everybody except the owner and administrators sees as the name of this app. Anyone can type any name,
     * but people really do arrive at the web address, so an app nobody checked is shown by that.
     */
    public function publicName(?string $returnAddress = null): string
    {
        return $this->verified() ? $this->name : ($this->webAddress($returnAddress) ?? 'An app without a web address');
    }

    /** The part of a return address that says whose website it is. Without one given, the first of the app. */
    public function webAddress(?string $returnAddress = null): ?string
    {
        $parts = parse_url($returnAddress ?? $this->redirect_uris[0] ?? '');
        if (! isset($parts['host'])) {
            return null;
        }

        return strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** Changes with everything an administrator looks at before verifying the app. */
    public function publicDetailsHash(): string
    {
        return hash('sha256', json_encode([$this->name, $this->logo_path, $this->redirect_uris], JSON_THROW_ON_ERROR));
    }

    /** Accepts the current client secret and, for a day after a normal change, the one before it. */
    public function acceptsSecret(string $secret): bool
    {
        if ($this->secret !== null && Hash::check($secret, $this->secret)) {
            return true;
        }

        return $this->previousSecretWorks() && Hash::check($secret, (string) $this->previous_secret);
    }

    public function previousSecretWorks(): bool
    {
        return $this->previous_secret !== null && $this->previous_secret_expires_at?->isFuture() === true;
    }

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

    /** Null for an app that is not deleted, or that was deleted before Aether kept the date. */
    public function restorableUntil(): ?CarbonInterface
    {
        return $this->revoked ? $this->deleted_at?->toImmutable()->addDays(self::DAYS_TO_RESTORE) : null;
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
