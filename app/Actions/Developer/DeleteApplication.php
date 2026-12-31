<?php

namespace App\Actions\Developer;

use App\Enums\ApplicationChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use App\Services\OAuth\RevokeClientCredentials;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteApplication
{
    public function __construct(private RevokeClientCredentials $revoke) {}

    /** The ability differs: an owner deletes their own application, an administrator anyone's. */
    public function handle(OAuthClient $application, string $ability = 'delete'): void
    {
        DB::transaction(function () use ($application, $ability): void {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize($ability, $client);
            // The record stays until the cleanup, so the app can be restored: see UndeleteApplication.
            $client->forceFill(['revoked' => true, 'deleted_at' => now(), 'deleted_by' => auth()->id()])->save();
            $this->revoke->handle($client);
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientDeleted]);
            $change = $ability === 'delete' ? ApplicationChange::Deleted : ApplicationChange::DeletedByAdministrator;
            User::find($client->owner_id)?->notify(new ApplicationSecurityChanged($change, $client->id, $client->name, FriendlyDate::inUtc(now())));
        });
    }
}
