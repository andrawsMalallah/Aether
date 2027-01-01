<?php

namespace App\Actions\Admin;

use App\Actions\Maintenance\DeleteUnverifiedAccounts;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdministrationLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Removes an account that nobody ever proved to be theirs, for example after a mistake in its address. */
class DeleteUnverifiedAccount
{
    public function __construct(private DeleteUnverifiedAccounts $accounts) {}

    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $lock = AdministrationLock::take($user);
            $person = $lock->person($user);
            Gate::forUser($lock->actor)->authorize('deleteUnverified', $person);
            abort_unless($this->accounts->unused()->whereKey($person->id)->exists(), 409);
            $this->accounts->delete([$person->id => $person->email]);
            // The entry keeps the ID and not the address, which may belong to somebody else.
            AuditLog::create(['user_id' => $lock->actor->id, 'target_user_id' => $person->id, 'event' => OAuthAuditEvent::UserDeleted]);
        });
    }
}
