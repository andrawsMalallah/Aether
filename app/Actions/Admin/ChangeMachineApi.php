<?php

namespace App\Actions\Admin;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChangeMachineApi
{
    /** Decides whether machine apps may be approved for this app. */
    public function handle(OAuthClient $application, bool $enabled): void
    {
        DB::transaction(function () use ($application, $enabled): void {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize($enabled ? 'turnOnApi' : 'turnOffApi', $client);
            // An empty list means "an API that no service may call yet". Turning it off forgets the approved services,
            // so turning it on again later never brings back old access.
            $client->forceFill(['introspection_client_ids' => $enabled ? [] : null])->save();
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id,
                'event' => $enabled ? OAuthAuditEvent::MachineApiTurnedOn : OAuthAuditEvent::MachineApiTurnedOff]);
        });
    }
}
