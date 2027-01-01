<?php

namespace App\Actions\Admin;

use App\Enums\AdministratorChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdministrationLock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Prepares an account for someone else, who takes it over at their first sign-in. Aether does not email them. */
class CreateAccount
{
    public const ADDRESS_TAKEN = 'This address already has an account.';

    public function handle(string $name, string $email, string $password, bool $administrator): User
    {
        try {
            return DB::transaction(function () use ($name, $email, $password, $administrator): User {
                $lock = AdministrationLock::take();
                Gate::forUser($lock->actor)->authorize('administerAny', User::class);
                $user = new User(compact('name', 'email', 'password'));
                // Two people know this password until its owner replaces it.
                $user->forceFill(['is_admin' => $administrator, 'must_change_password' => true])->save();
                AuditLog::create(['user_id' => $lock->actor->id, 'target_user_id' => $user->id, 'event' => OAuthAuditEvent::UserCreated,
                    'details' => ['type' => $administrator ? 'administrator' : 'user']]);
                if ($administrator) {
                    $lock->tellAdministrators(AdministratorChange::Created, $user);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Somebody registered the address after the form was checked.
            throw ValidationException::withMessages(['email' => self::ADDRESS_TAKEN])->redirectTo(route('admin.users.create'));
        }
    }
}
