<?php

namespace App\Actions\Admin;

use App\Enums\AccountChange;
use App\Enums\AdministratorChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Services\AdministrationLock;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RestoreUser
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $lock = AdministrationLock::take($user);
            $locked = $lock->person($user);
            Gate::forUser($lock->actor)->authorize('restore', $locked);
            $locked->forceFill(['suspended_at' => null])->save();
            AuditLog::create(['user_id' => $lock->actor->id, 'target_user_id' => $locked->id, 'event' => OAuthAuditEvent::UserRestored]);
            $locked->notify(new AccountSecurityChanged(AccountChange::AccountRestored, FriendlyDate::inUtc(now())));
            if ($locked->is_admin) {
                $lock->tellAdministrators(AdministratorChange::Restored, $locked);
            }
        });
    }
}
