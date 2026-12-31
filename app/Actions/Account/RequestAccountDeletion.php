<?php

namespace App\Actions\Account;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\AccountDeletionRequested;
use App\Services\RevokeAccountAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RequestAccountDeletion
{
    /**
     * The data pages, the terms and the privacy policy state this number too. The cleanup runs weekly,
     * so they promise erasure within 37 days.
     */
    public const DAYS_TO_CANCEL = 30;

    public function __construct(private RevokeAccountAccess $revoke) {}

    public function handle(User $user): void
    {
        Gate::authorize('requestDeletion', $user);
        DB::transaction(function () use ($user): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('requestDeletion', $locked);
            if (OAuthClient::where('owner_type', $locked->getMorphClass())->where('owner_id', $locked->id)->where('revoked', false)->exists()) {
                throw ValidationException::withMessages(['confirm' => 'Delete the apps you registered first, even suspended ones.']);
            }
            $locked->forceFill(['deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays(self::DAYS_TO_CANCEL),
                'pending_email' => null, 'pending_email_requested_at' => null])->save();
            $this->revoke->handle($locked);
            AuditLog::create(['user_id' => $locked->id, 'event' => OAuthAuditEvent::AccountDeletionRequested]);
            $locked->notify(new AccountDeletionRequested($locked->deletion_due_at->toISOString()));
        });
    }
}
