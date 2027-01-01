<?php

namespace App\Models;

use App\Enums\SetupStep;
use App\Notifications\ResetAccountPassword;
use App\Notifications\VerifyAccountEmail;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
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
 * @property bool $must_change_password the password is temporary: someone else chose it
 * @property bool $must_change_email the address is a placeholder, as the seeded administrator has
 * @property string|null $two_factor_replacement_secret waits, encrypted, for a code from the new phone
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
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_replacement_secret'];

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
            'must_change_password' => 'boolean',
            'must_change_email' => 'boolean',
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

    /** The first thing this account still has to do, or null. RequireFinishedSetup keeps all other pages closed. */
    public function nextSetupStep(): ?SetupStep
    {
        return match (true) {
            $this->must_change_password, $this->must_change_email && $this->pending_email === null => SetupStep::Credentials,
            $this->pending_email !== null, ! $this->hasVerifiedEmail() => SetupStep::VerifyEmail,
            $this->is_admin && ! $this->hasEnabledTwoFactorAuthentication() => SetupStep::TwoFactor,
            default => null,
        };
    }

    /**
     * Who may choose a new password by email. An address that was mistyped belongs to someone else, who must not
     * get into an account that waits for its person, nor into one whose person already corrected the address, nor
     * into administration.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function mayResetPassword(Builder $query): Builder
    {
        return $query->where('must_change_password', false)->where(fn (Builder $proven): Builder => $proven->whereNotNull('email_verified_at')
            ->orWhere(fn (Builder $unproven): Builder => $unproven->where('is_admin', false)->whereNull('pending_email')));
    }

    public function canAccessAdministration(): bool
    {
        return $this->accountAvailable() && $this->is_admin && $this->nextSetupStep() === null;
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
