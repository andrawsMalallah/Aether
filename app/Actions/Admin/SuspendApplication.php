<?php

namespace App\Actions\Admin;

use App\Enums\ApplicationChange;
use App\Enums\OAuthAuditEvent;
use App\Enums\OAuthClientStatus;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use App\Services\OAuth\RevokeCredentials;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SuspendApplication
{
    public function __construct(private RevokeCredentials $revoke) {}

    public function handle(OAuthClient $application): void
    {
        DB::transaction(function () use ($application): void {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('suspend', $client);
            $firstPartyLost = $client->first_party;
            // Its owner can bring a restored app back to Live, but only an administrator may skip the consent screen.
            $client->forceFill(['status' => OAuthClientStatus::Suspended, 'first_party' => false])->save();
            $this->revoke->forClient($client);
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientSuspended,
                'details' => $firstPartyLost ? ['removed' => ['first-party mark']] : null]);
            User::find($client->owner_id)?->notify(new ApplicationSecurityChanged(
                $firstPartyLost ? ApplicationChange::FirstPartySuspended : ApplicationChange::Suspended,
                $client->id, $client->name, FriendlyDate::inUtc(now()),
            ));
        });
    }
}
