<?php

namespace App\Actions\Developer;

use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Services\OAuth\RevokeClientCredentials;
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
            // Retain the client ID and audit references; revoked clients cannot be restored.
            $client->forceFill(['revoked' => true])->save();
            $this->revoke->handle($client);
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientDeleted]);
        });
    }
}
