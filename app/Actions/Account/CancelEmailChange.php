<?php

namespace App\Actions\Account;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CancelEmailChange
{
    /** Runs under the person's lock, which SerializeAccountIdentityChanges holds for this request. */
    public function handle(User $user): void
    {
        abort_if($user->pending_email === null, 403);
        DB::transaction(function () use ($user): void {
            $user->forceFill(['pending_email' => null, 'pending_email_requested_at' => null])->save();
            AuditLog::create(['user_id' => $user->id, 'event' => OAuthAuditEvent::EmailChangeCancelled]);
        });
    }
}
