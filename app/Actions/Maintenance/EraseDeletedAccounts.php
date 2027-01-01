<?php

namespace App\Actions\Maintenance;

use App\Enums\OAuthAuditEvent;
use App\Models\AccountExport;
use App\Models\AuditLog;
use App\Models\Consent;
use App\Models\OAuthClient;
use App\Models\User;
use App\Services\PrivateStorage;
use App\Services\RevokeAccountAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use RuntimeException;
use Throwable;

/** Erases accounts whose owner asked for deletion and did not change their mind in time. */
class EraseDeletedAccounts
{
    public function __construct(private RevokeAccountAccess $revoke) {}

    public function handle(): int
    {
        $erased = 0;
        $failed = 0;
        User::whereNotNull('deletion_requested_at')->where('deletion_due_at', '<=', now())->whereNull('anonymized_at')
            ->select('id')->chunkById(250, function (Collection $users) use (&$erased, &$failed): void {
                foreach ($users as $user) {
                    try {
                        $erased += $this->erase($user->id);
                    } catch (Throwable $exception) {
                        // One account that cannot be erased yet must not keep the others.
                        report($exception);
                        $failed++;
                    }
                }
            });
        if ($failed > 0) {
            throw new RuntimeException('Some deleted accounts could not be erased.');
        }

        return $erased;
    }

    /** Erases one account that is due and returns how many. Also used by account:delete. */
    public function erase(int $userId): int
    {
        return DB::transaction(function () use ($userId): int {
            $user = User::whereKey($userId)->lockForUpdate()->first();
            if (! $user || $user->anonymized_at !== null || $user->deletion_requested_at === null || $user->deletion_due_at === null || $user->deletion_due_at->isFuture()) {
                return 0;
            }
            // An administrator is erased only after another one has suspended them, see account:delete.
            if (($user->is_admin && $user->suspended_at === null) || OAuthClient::where('owner_type', $user->getMorphClass())->where('owner_id', $user->id)->where('revoked', false)->exists()) {
                throw new RuntimeException('Account deletion requires operator review.');
            }
            $this->revoke->handle($user);
            AccountExport::where('user_id', $user->id)->orderBy('id')->chunkById(250, function (Collection $exports): void {
                foreach ($exports as $export) {
                    $locked = AccountExport::whereKey($export->id)->lockForUpdate()->firstOrFail();
                    if (! PrivateStorage::disk()->delete([$locked->relativePath(), $locked->relativePath().'.partial'])) {
                        throw new RuntimeException('Account export cleanup failed.');
                    }
                    $locked->delete();
                }
            });
            if ($user->avatar_path !== null && ! PrivateStorage::disk()->delete($user->avatar_path)) {
                throw new RuntimeException('Account avatar cleanup failed.');
            }
            Passport::token()->newQuery()->where('user_id', $user->id)->select('id')->chunkById(250, function (Collection $tokens): void {
                Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokens->modelKeys())->delete();
                Passport::token()->newQuery()->whereIn('id', $tokens->modelKeys())->delete();
            });
            Passport::authCode()->newQuery()->where('user_id', $user->id)->delete();
            Consent::where('user_id', $user->id)->delete();
            // The entries stay as a record of what happened, without where the person was.
            AuditLog::where('user_id', $user->id)->update(['ip_address' => null, 'browser' => null]);
            // Keep stable audit/client ownership references without preserving login identity.
            $user->forceFill([
                'name' => 'Deleted account', 'email' => 'deleted-'.Str::uuid().'@accounts.invalid',
                'password' => Str::random(80), 'email_verified_at' => null, 'remember_token' => null,
                'avatar_path' => null, 'pending_email' => null, 'pending_email_requested_at' => null,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
                'two_factor_replacement_secret' => null, 'must_change_password' => false, 'must_change_email' => false,
                'is_developer' => false, 'is_admin' => false, 'anonymized_at' => now(), 'deletion_due_at' => null,
            ])->save();
            AuditLog::create(['user_id' => $user->id, 'event' => OAuthAuditEvent::AccountDeleted]);

            return 1;
        });
    }
}
