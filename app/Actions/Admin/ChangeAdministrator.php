<?php

namespace App\Actions\Admin;

use App\Enums\AccountChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityChanged;
use App\Notifications\AdministratorsChanged;
use App\Support\FriendlyDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

class ChangeAdministrator
{
    public function handle(User $user, bool $administrator): void
    {
        DB::transaction(function () use ($user, $administrator): void {
            // Every administrator is locked, always in one order. Otherwise two of them could remove each other
            // at the same moment and leave nobody.
            $locked = User::query()->where('is_admin', true)->orWhere('id', $user->id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $locked->get(auth()->id()) ?? throw new AuthorizationException;
            $person = $locked->get($user->id) ?? throw new AuthorizationException;
            Gate::forUser($actor)->authorize($administrator ? 'addAdministrator' : 'removeAdministrator', $person);
            $person->forceFill(['is_admin' => $administrator])->save();
            AuditLog::create(['user_id' => $actor->id, 'target_user_id' => $person->id,
                'event' => $administrator ? OAuthAuditEvent::AdministratorAdded : OAuthAuditEvent::AdministratorRemoved]);

            $time = FriendlyDate::inUtc(now());
            $person->notify(new AccountSecurityChanged($administrator ? AccountChange::AdministratorAdded : AccountChange::AdministratorRemoved, $time));
            Notification::send($locked->except([$actor->id, $person->id]), new AdministratorsChanged($administrator, $person->name, $actor->name, $time));
        });
    }
}
