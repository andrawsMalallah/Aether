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
use Laravel\Passport\ClientRepository;

class RegenerateApplicationSecret
{
    public function __construct(private ClientRepository $clients, private RevokeClientCredentials $revoke) {}

    public function handle(OAuthClient $application): OAuthClient
    {
        return DB::transaction(function () use ($application): OAuthClient {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('regenerateSecret', $client);
            $this->clients->regenerateSecret($client);
            $this->revoke->handle($client);
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientSecretRegenerated]);
            User::find($client->owner_id)?->notify(new ApplicationSecurityChanged(ApplicationChange::SecretReplaced, $client->id, $client->name, FriendlyDate::inUtc(now())));

            return $client;
        });
    }
}
