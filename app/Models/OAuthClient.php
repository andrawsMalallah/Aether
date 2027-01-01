<?php

namespace App\Models;

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Rules\WebApplicationUrl;
use App\Services\OAuth\BrowserAppOrigins;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Client;
use Laravel\Passport\Scope;
use League\OAuth2\Server\RedirectUriValidators\RedirectUriValidator;

/**
 * @property string|null $secret
 * @property list<string> $redirect_uris
 * @property list<string>|null $post_logout_redirect_uris where people may go after they sign out
 * @property string|null $privacy_url the privacy policy of the app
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
    protected $fillable = ['name', 'redirect_uris', 'post_logout_redirect_uris', 'logo_path', 'homepage_url', 'privacy_url'];

    /** @var list<string> */
    protected $hidden = ['secret', 'previous_secret'];

    /** @var array<string, string> */
    protected $casts = [
        'grant_types' => 'array',
        'redirect_uris' => 'array',
        'post_logout_redirect_uris' => 'array',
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

    /** Whether an administrator checked the name, logo, privacy link and return addresses this app has now. */
    public function verified(): bool
    {
        return $this->verified_at !== null;
    }

    /** The name others see. An unchecked app is shown by its web address, as anyone can type any name. */
    public function publicName(?string $returnAddress = null): string
    {
        return $this->verified() ? $this->name : ($this->webAddress($returnAddress) ?? 'An app without a web address');
    }

    /** The address of the logo, for its owner and administrators. */
    public function logoUrl(): ?string
    {
        // The version changes with the logo; otherwise the browser would keep showing the old one.
        return $this->logo_path
            ? route('passport.client.logo', ['client' => $this->id, 'version' => hash('xxh32', $this->logo_path)]) : null;
    }

    /** What everybody else sees: a logo is as easy to make up as a name, so only a checked app shows one. */
    public function publicLogoUrl(): ?string
    {
        return $this->verified() ? $this->logoUrl() : null;
    }

    /** Shown to others only for a checked app, so Aether passes on no link nobody looked at. */
    public function publicPrivacyUrl(): ?string
    {
        return $this->verified() ? $this->privacy_url : null;
    }

    public function acceptsReturnAddress(string $address): bool
    {
        return $this->matchesRegistered($address, $this->redirect_uris);
    }

    public function acceptsLogoutAddress(string $address): bool
    {
        return $this->matchesRegistered($address, $this->post_logout_redirect_uris ?? []);
    }

    /** Whether people come back to a program that listens on their own computer, instead of to a website. */
    public function returnsToInstalledApp(string $address): bool
    {
        return $this->app_type === OAuthAppType::Mobile && in_array(parse_url($address, PHP_URL_HOST), WebApplicationUrl::LOCAL_ADDRESSES, true);
    }

    /** Whether both belong to one developer, or are one and the same app. */
    public function sameDeveloperAs(self $other): bool
    {
        return $this->is($other) || ($this->owner_id !== null && $this->owner_type === $other->owner_type
            && (string) $this->owner_id === (string) $other->owner_id);
    }

    /**
     * Addresses must be the same, letter for letter. An installed app cannot know in advance which port is free
     * on someone's computer, so there the library ignores the port, and only on 127.0.0.1 and [::1] (RFC 8252).
     *
     * @param  list<string>  $registered
     */
    private function matchesRegistered(string $address, array $registered): bool
    {
        return in_array($address, $registered, true)
            || ($this->app_type === OAuthAppType::Mobile && (new RedirectUriValidator($registered))->validateRedirectUri($address));
    }

    /** The part of a return address that says whose website it is. Without one given, the first of the app. */
    public function webAddress(?string $returnAddress = null): ?string
    {
        $address = $returnAddress ?? $this->redirect_uris[0] ?? '';
        if ($this->returnsToInstalledApp($address)) {
            // The number of this computer says nothing about the app, and looks like a fault.
            return 'An app on your computer';
        }
        $parts = parse_url($address);
        if (! isset($parts['host'])) {
            return null;
        }

        return strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /** Changes with everything an administrator looks at before verifying the app. */
    public function publicDetailsHash(): string
    {
        return hash('sha256', json_encode([$this->name, $this->logo_path, $this->privacy_url, $this->redirect_uris], JSON_THROW_ON_ERROR));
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

    /** First-party apps skip consent. Any program can listen on localhost, so only https counts. */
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

    /** An administrator signs in to no app: whoever takes over an app gets no way towards administration. */
    public function acceptsUser(User $user): bool
    {
        return ! $this->revoked && ! $this->ownerSuspended() && $user->accountAvailable() && $user->hasVerifiedEmail() && ! $user->is_admin && match ($this->status) {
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

    /** Whether the app works now. available() ignores a suspended owner. */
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
