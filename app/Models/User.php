<?php

namespace App\Models;

use App\Notifications\ResetAccountPassword;
use App\Notifications\VerifyAccountEmail;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property string $public_id
 * @property CarbonImmutable|null $pending_email_requested_at
 * @property Carbon|null $email_verified_at
 * @property bool $is_developer
 * @property bool $is_admin
 * @property CarbonImmutable|null $deletion_requested_at
 * @property CarbonImmutable|null $deletion_due_at
 * @property CarbonImmutable|null $anonymized_at
 * @property CarbonImmutable|null $suspended_at
 */
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'password'];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected static function booted(): void
    {
        // Apps know the person by this ID, so it never changes. Fully random: an ordered UUID would show
        // when the account was made. The column has its own default; this makes the ID known right away.
        static::creating(function (User $user): void {
            $user->public_id ??= (string) Str::uuid();
        });
    }

    public function resolveRouteBinding(mixed $value, mixed $field = null): ?Model
    {
        // Model binding also runs with cached routes; digit-only URI constraints do not bound bigint values.
        if (($field ?? $this->getRouteKeyName()) === $this->getKeyName()) {
            if (! is_string($value) && ! is_int($value)) {
                return null;
            }
            $value = ltrim((string) $value, '0');
            if (! ctype_digit($value) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return null;
            }
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyAccountEmail);
    }

    public function sendPasswordResetNotification(mixed $token): void
    {
        $this->notify(new ResetAccountPassword($token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'is_developer' => 'boolean',
            'email_verified_at' => 'datetime',
            'pending_email_requested_at' => 'immutable_datetime',
            'password' => 'hashed',
            'deletion_requested_at' => 'immutable_datetime',
            'deletion_due_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** The version changes with the photo; otherwise the browser would keep showing the old one. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('account.avatar', ['version' => hash('xxh32', $this->avatar_path)]) : null;
    }

    public function canAccessAdministration(): bool
    {
        return $this->accountAvailable() && $this->is_admin && $this->hasVerifiedEmail() && $this->hasEnabledTwoFactorAuthentication();
    }

    public function accountAvailable(): bool
    {
        return $this->deletion_requested_at === null && $this->anonymized_at === null && $this->suspended_at === null;
    }

    public function deletionCancellable(): bool
    {
        return $this->anonymized_at === null && $this->suspended_at === null && $this->deletion_requested_at !== null && $this->deletion_due_at?->isFuture() === true;
    }
}
