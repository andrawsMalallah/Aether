<?php

namespace App\Actions\Admin;

use App\Enums\ApplicationChange;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use App\Support\FriendlyDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChangeFirstParty
{
    /** People sign in to a first-party app without being asked to allow it. */
    public function handle(OAuthClient $application, bool $firstParty): void
    {
        DB::transaction(function () use ($application, $firstParty): void {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize($firstParty ? 'addFirstParty' : 'removeFirstParty', $client);
            $client->forceFill(['first_party' => $firstParty])->save();
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id,
                'event' => $firstParty ? OAuthAuditEvent::FirstPartyAdded : OAuthAuditEvent::FirstPartyRemoved]);
            User::find($client->owner_id)?->notify(new ApplicationSecurityChanged(
                $firstParty ? ApplicationChange::FirstPartyAdded : ApplicationChange::FirstPartyRemoved,
                $client->id, $client->name, FriendlyDate::inUtc(now()),
            ));
        });
    }
}
