<?php

namespace App\Policies;

use App\Enums\OAuthAppType;
use App\Enums\OAuthClientStatus;
use App\Models\OAuthClient;
use App\Models\User;

class OAuthClientPolicy
{
    public function administerAny(User $user): bool
    {
        return $user->canAccessAdministration();
    }

    public function administer(User $user, OAuthClient $client): bool
    {
        return $this->administerAny($user);
    }

    public function suspend(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && $client->available();
    }

    public function revokeTokens(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && $client->available();
    }

    /** Covers only what a developer could have deleted themselves. */
    public function deleteAsAdministrator(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && ! $client->revoked && $client->supportsDeveloperManagement();
    }

    public function restore(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && ! $client->revoked && $client->status === OAuthClientStatus::Suspended;
    }

    /** Undoes a deletion. "restore" above ends a suspension. */
    public function undeleteAsAdministrator(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && $this->canComeBack($client);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function approveMachine(User $user, OAuthClient $client): bool
    {
        if (! $this->administer($user, $client) || $client->revoked || $client->status !== OAuthClientStatus::Testing
            || $client->app_type !== OAuthAppType::Machine || ! $client->supportsDeveloperManagement()
            || $client->owner_type !== (new User)->getMorphClass() || $client->owner_id === null) {
            return false;
        }

        return User::query()->whereKey($client->owner_id)->where('is_developer', true)->whereNotNull('email_verified_at')->whereNull('suspended_at')->exists();
    }

    public function approveMachineResource(User $user, OAuthClient $resource): bool
    {
        // A non-null list, including an empty one, marks an operator-configured resource.
        return $this->administer($user, $resource) && $resource->available() && $resource->status === OAuthClientStatus::Live
            && $resource->app_type === OAuthAppType::Web && $resource->confidential() && is_array($resource->introspection_client_ids);
    }

    public function turnOnApi(User $user, OAuthClient $client): bool
    {
        // Only a web app has a server that can keep the secret it needs to check tokens.
        return $this->administer($user, $client) && $client->available() && $client->app_type === OAuthAppType::Web
            && $client->confidential() && $client->introspection_client_ids === null;
    }

    public function turnOffApi(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && ! $client->revoked && $client->introspection_client_ids !== null;
    }

    public function verify(User $user, OAuthClient $client): bool
    {
        // Nobody signs in to a machine app, so nobody but its owner and administrators sees its name.
        return $this->administer($user, $client) && $client->available() && ! $client->verified() && $client->app_type !== OAuthAppType::Machine;
    }

    public function removeVerification(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && ! $client->revoked && $client->verified();
    }

    public function addFirstParty(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && ! $client->first_party && $client->canBeFirstParty();
    }

    public function removeFirstParty(User $user, OAuthClient $client): bool
    {
        return $this->administer($user, $client) && ! $client->revoked && $client->first_party;
    }

    public function view(User $user, OAuthClient $client): bool
    {
        return ! $client->revoked && $this->owns($user, $client);
    }

    public function update(User $user, OAuthClient $client): bool
    {
        return $this->view($user, $client) && $client->supportsDeveloperManagement() && $client->available();
    }

    public function regenerateSecret(User $user, OAuthClient $client): bool
    {
        return $this->update($user, $client) && in_array($client->app_type, [OAuthAppType::Web, OAuthAppType::Machine], true) && $client->confidential();
    }

    public function delete(User $user, OAuthClient $client): bool
    {
        return $this->view($user, $client) && $client->supportsDeveloperManagement();
    }

    /** An app that an administrator deleted stays deleted until an administrator restores it. */
    public function undelete(User $user, OAuthClient $client): bool
    {
        return $this->owns($user, $client) && $client->deleted_by === $user->id && $this->canComeBack($client);
    }

    public function publish(User $user, OAuthClient $client): bool
    {
        return $this->update($user, $client) && $client->app_type !== OAuthAppType::Machine && $client->status === OAuthClientStatus::Testing;
    }

    public function viewAny(User $user): bool
    {
        return $user->accountAvailable() && $user->hasVerifiedEmail() && $user->is_developer;
    }

    public function introspectToken(?User $user, OAuthClient $client): bool
    {
        return $client->usable() && $client->status === OAuthClientStatus::Live
            && $client->confidential() && $client->app_type === OAuthAppType::Web
            && ($client->introspection_client_ids ?? []) !== [];
    }

    public function revokeToken(?User $user, OAuthClient $client, string $authenticatedClientId): bool
    {
        return $client->getKey() === $authenticatedClientId;
    }

    public function authorize(User $user, OAuthClient $client): bool
    {
        return $client->acceptsUser($user);
    }

    public function viewLogo(User $user, OAuthClient $client): bool
    {
        return ($client->verified() && $this->authorize($user, $client)) || $this->view($user, $client) || $this->administer($user, $client);
    }

    private function owns(User $user, OAuthClient $client): bool
    {
        return $this->viewAny($user) && $client->owner_type === $user->getMorphClass()
            && (string) $client->owner_id === (string) $user->getKey();
    }

    private function canComeBack(OAuthClient $client): bool
    {
        if ($client->restorableUntil()?->isFuture() !== true || ! $client->supportsDeveloperManagement()) {
            return false;
        }

        // An account cannot be erased while it has an app, so none may return to one that is being deleted.
        return ! $client->owner instanceof User || ($client->owner->deletion_requested_at === null && $client->owner->anonymized_at === null);
    }
}
