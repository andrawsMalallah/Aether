<?php

namespace App\Actions\Developer;

use App\Enums\ApplicationChange;
use App\Enums\OAuthAuditEvent;
use App\Enums\OAuthClientStatus;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use App\Support\ApplicationLimit;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\ClientRepository;

class UndeleteApplication
{
    public function __construct(private ClientRepository $clients) {}

    /**
     * Brings a deleted app back. The ability differs: see OAuthClientPolicy.
     * An app that uses a secret comes back with a new one, in plainSecret.
     */
    public function handle(OAuthClient $application, string $ability = 'undelete'): OAuthClient
    {
        return DB::transaction(function () use ($application, $ability): OAuthClient {
            // The app first, then the person, like token requests. The lock on the person keeps a new app
            // or the deletion of the account from slipping in between the checks and the change.
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $owner = User::whereKey($client->owner_id)->lockForUpdate()->first();
            Gate::authorize($ability, $client);
            if ($owner !== null && ($limit = ApplicationLimit::reachedBy($owner)) !== null) {
                throw ValidationException::withMessages(['confirm' => $ability === 'undelete'
                    ? "You can have up to {$limit} apps. Delete one you no longer use first."
                    : "The owner already has {$limit} apps, the most one person can have."]);
            }

            $firstPartyLost = $client->first_party;
            $client->forceFill([
                'revoked' => false, 'deleted_at' => null, 'deleted_by' => null,
                // Otherwise deleting and restoring an app would be a way around a suspension.
                'status' => $client->status === OAuthClientStatus::Suspended ? OAuthClientStatus::Suspended : OAuthClientStatus::Testing,
                // Its owner can bring it back to Live, but only an administrator may skip the consent screen.
                'first_party' => false,
                'previous_secret' => null, 'previous_secret_expires_at' => null,
            ])->save();
            if ($client->confidential()) {
                $this->clients->regenerateSecret($client);
            }
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientUndeleted,
                'details' => $firstPartyLost ? ['removed' => ['first-party mark']] : null]);
            $change = $ability === 'undelete' ? ApplicationChange::Undeleted : ApplicationChange::UndeletedByAdministrator;
            $owner?->notify(new ApplicationSecurityChanged($change, $client->id, $client->name, FriendlyDate::inUtc(now())));

            return $client;
        });
    }
}
