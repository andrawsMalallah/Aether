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

    /** An administrator loses the role first, so nobody can lock the others out with one press. */
    public function suspend(User $authenticatedUser, User $user): bool
    {
        return $this->administersPerson($authenticatedUser, $user) && $user->suspended_at === null && $user->anonymized_at === null;
    }

    public function restore(User $authenticatedUser, User $user): bool
    {
        return $this->administersPerson($authenticatedUser, $user) && $user->suspended_at !== null && $user->anonymized_at === null;
    }

    public function signOut(User $authenticatedUser, User $user): bool
    {
        return $this->administersPerson($authenticatedUser, $user) && $user->accountAvailable();
    }

    public function requirePasswordReset(User $authenticatedUser, User $user): bool
    {
        return $this->administersPerson($authenticatedUser, $user) && $user->accountAvailable();
    }

    public function addAdministrator(User $authenticatedUser, User $user): bool
    {
        return $this->administersPerson($authenticatedUser, $user) && $user->accountAvailable()
            && $user->hasVerifiedEmail() && $user->hasEnabledTwoFactorAuthentication();
    }

    /** Never yourself: that way one administrator always remains. */
    public function removeAdministrator(User $authenticatedUser, User $user): bool
    {
        return $this->administer($authenticatedUser, $user) && $user->is_admin && ! $authenticatedUser->is($user);
    }

    private function administersPerson(User $authenticatedUser, User $user): bool
    {
        return $this->administer($authenticatedUser, $user) && ! $user->is_admin && ! $authenticatedUser->is($user);
    }

    public function enableDeveloper(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable() && $user->hasVerifiedEmail();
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
        return $authenticatedUser->is($user) && $user->accountAvailable() && $user->hasVerifiedEmail();
    }

    public function update(User $authenticatedUser, User $user): bool
    {
        return $authenticatedUser->is($user) && $user->accountAvailable();
    }
}
