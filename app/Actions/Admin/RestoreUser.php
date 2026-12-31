<?php

namespace App\Actions\Admin;

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RestoreUser
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('restore', $locked);
            $locked->forceFill(['suspended_at' => null])->save();
            AuditLog::create(['user_id' => auth()->id(), 'target_user_id' => $locked->id, 'event' => OAuthAuditEvent::UserRestored]);
            $locked->notify(new AccountSecurityChanged(AccountChange::AccountRestored, FriendlyDate::inUtc(now())));
        });
    }
}
