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
use Illuminate\Validation\ValidationException;

class ChangeVerification
{
    /** @param string $seen the publicDetailsHash() of the app as the administrator saw it */
    public function verify(OAuthClient $application, string $seen): void
    {
        $this->change($application, 'verify', function (OAuthClient $client) use ($seen): void {
            // Otherwise the owner could swap in another name between the look and the click.
            if (! hash_equals($client->publicDetailsHash(), $seen)) {
                throw ValidationException::withMessages(['confirm' => 'This app changed while you had the page open. The page now shows the new details, so look at them first.'])
                    ->redirectTo(route('admin.apps.show', $client));
            }
            $client->verified_at = now();
        }, OAuthAuditEvent::ClientVerified, ApplicationChange::Verified);
    }

    public function remove(OAuthClient $application): void
    {
        $this->change($application, 'removeVerification', function (OAuthClient $client): void {
            $client->verified_at = null;
        }, OAuthAuditEvent::ClientVerificationRemoved, ApplicationChange::VerificationRemoved);
    }

    /** @param callable(OAuthClient): void $apply */
    private function change(OAuthClient $application, string $ability, callable $apply, OAuthAuditEvent $event, ApplicationChange $change): void
    {
        DB::transaction(function () use ($application, $ability, $apply, $event, $change): void {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize($ability, $client);
            $apply($client);
            $client->save();
            AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => $event]);
            User::find($client->owner_id)?->notify(new ApplicationSecurityChanged($change, $client->id, $client->name, FriendlyDate::inUtc(now())));
        });
    }
}
