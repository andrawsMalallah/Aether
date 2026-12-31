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

    private const HOURS_OLD_SECRET_WORKS = 24;

    /** Stopping the old secret at once interrupts the app, but is needed when someone else may know it. */
    public function handle(OAuthClient $application, bool $stopOldSecret = true): OAuthClient
    {
        return DB::transaction(function () use ($application, $stopOldSecret): OAuthClient {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('regenerateSecret', $client);
            $client->forceFill([
                'previous_secret' => $stopOldSecret ? null : $client->secret,
                'previous_secret_expires_at' => $stopOldSecret ? null : now()->addHours(self::HOURS_OLD_SECRET_WORKS),
            ]);
            $this->clients->regenerateSecret($client);
            if ($stopOldSecret) {
                $this->revoke->handle($client);
            }
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientSecretRegenerated,
                'details' => ['old secret' => $stopOldSecret ? 'stopped at once' : 'works for '.self::HOURS_OLD_SECRET_WORKS.' more hours']]);
            User::find($client->owner_id)?->notify(new ApplicationSecurityChanged($stopOldSecret ? ApplicationChange::SecretStopped : ApplicationChange::SecretReplaced, $client->id, $client->name, FriendlyDate::inUtc(now())));

            return $client;
        });
    }
}
