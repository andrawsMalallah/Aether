<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function requestDeletion(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable() && $user->hasVerifiedEmail() && ! $user->is_admin;
    }

    public function cancelDeletion(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->deletionCancellable();
    }

    public function administerAny(User $authenticatedUser): bool
    {
        return $authenticatedUser->canAccessAdministration();
    }

    public function administer(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->canAccessAdministration();
    }

    /** Also another administrator. Never yourself: that way one who can sign in always remains. */
    public function suspend(User $authenticatedUser, User $user): bool
    {
        return $this->administersOther($authenticatedUser, $user) && $user->suspended_at === null && $user->anonymized_at === null;
    }

    public function restore(User $authenticatedUser, User $user): bool
    {
        return $this->administersOther($authenticatedUser, $user) && $user->suspended_at !== null && $user->anonymized_at === null;
    }

    public function signOut(User $authenticatedUser, User $user): bool
    {
        return $this->administersPerson($authenticatedUser, $user) && $user->accountAvailable();
    }

    /** The link goes to the address of the account, so that has to be proven first. */
    public function requirePasswordReset(User $authenticatedUser, User $user): bool
    {
        return $this->administersPerson($authenticatedUser, $user) && $user->accountAvailable()
            && $user->hasVerifiedEmail() && ! $user->must_change_password;
    }

    /** Only what nobody ever proved to be theirs. Every other account is for its owner to delete. */
    public function deleteUnverified(User $authenticatedUser, User $user): bool
    {
        return $this->administersOther($authenticatedUser, $user) && ! $user->hasVerifiedEmail() && $user->accountAvailable();
    }

    private function administersOther(User $authenticatedUser, User $user): bool
    {
        return $this->administer($authenticatedUser, $user) && ! $authenticatedUser->is($user);
    }

    private function administersPerson(User $authenticatedUser, User $user): bool
    {
        return $this->administersOther($authenticatedUser, $user) && ! $user->is_admin;
    }

    /** An administrator only administers: no apps of their own, and no apps to sign in to. */
    public function enableDeveloper(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable() && $user->hasVerifiedEmail() && ! $user->is_admin;
    }

    public function view(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable();
    }

    public function exportData(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable() && $user->hasVerifiedEmail();
    }

    public function manageSessions(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable() && $user->hasVerifiedEmail();
    }

    public function viewConnectedApps(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable() && $user->hasVerifiedEmail() && ! $user->is_admin;
    }

    /** Administration always needs it, so an administrator can only move it to another phone. */
    public function disableTwoFactor(User $authenticatedUser, User $user): bool
    {
        return $this->update($authenticatedUser, $user) && ! ($user->is_admin && $user->hasEnabledTwoFactorAuthentication());
    }

    public function replaceTwoFactor(User $authenticatedUser, User $user): bool
    {
        return $this->update($authenticatedUser, $user) && $user->canAccessAdministration();
    }

    public function update(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable();
    }
}
