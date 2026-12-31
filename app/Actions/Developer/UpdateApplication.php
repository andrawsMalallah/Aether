<?php

namespace App\Actions\Developer;

use App\Enums\ApplicationChange;
use App\Enums\OAuthAppType;
use App\Enums\OAuthAuditEvent;
use App\Models\AuditLog;
use App\Models\OAuthClient;
use App\Models\User;
use App\Notifications\ApplicationSecurityChanged;
use App\Services\PrivateStorage;
use App\Support\FriendlyDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;

class UpdateApplication
{
    /** How the audit log names each setting. */
    private const SETTINGS = [
        'name' => 'name', 'homepage_url' => 'homepage', 'redirect_uris' => 'return addresses',
        'allowed_scopes' => 'permissions', 'logo_path' => 'logo',
    ];

    /** @param array{name: string, homepage_url?: string|null, redirect_uris?: list<string>, scopes?: list<string>, logo?: UploadedFile|null} $data */
    public function handle(OAuthClient $application, array $data, bool $passwordConfirmed): void
    {
        DB::transaction(function () use ($application, $data, $passwordConfirmed): void {
            $client = OAuthClient::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update', $client);
            $client->forceFill([
                'name' => $data['name'], 'homepage_url' => $data['homepage_url'] ?? null,
            ]);
            // Machine API permissions belong to administrators, never owner settings.
            if ($client->app_type !== OAuthAppType::Machine) {
                $client->forceFill(['redirect_uris' => $data['redirect_uris'] ?? [], 'allowed_scopes' => $data['scopes'] ?? []]);
            }
            $addressesChanged = $client->isDirty('redirect_uris');
            // Someone at an unlocked computer could otherwise send people's sign-ins to an address of their own.
            if ($addressesChanged && ! $passwordConfirmed) {
                throw ValidationException::withMessages(['current_password' => 'Enter your password to change the return addresses.'])
                    ->redirectTo(route('developer.apps.edit', $client));
            }
            if (isset($data['logo'])) {
                $logoPath = $data['logo']->store('oauth-client-logos', PrivateStorage::name());
                abort_if($logoPath === false, 500, 'The logo could not be stored. Please try again.');
                // The weekly cleanup removes the previous logo; until then only the current one is served.
                $client->logo_path = $logoPath;
            }
            if ($client->isDirty()) {
                // Already-issued codes otherwise retain their original redirect until expiry.
                if ($addressesChanged) {
                    Passport::authCode()->newQuery()->where('client_id', $client->id)
                        ->where('revoked', false)->update(['revoked' => true]);
                }
                $details = $this->describeChange($client);
                $client->save();
                AuditLog::create(['user_id' => auth()->id(), 'client_id' => $client->id, 'event' => OAuthAuditEvent::ClientUpdated, 'details' => $details]);
                if ($addressesChanged) {
                    User::find($client->owner_id)?->notify(new ApplicationSecurityChanged(ApplicationChange::ReturnAddressesChanged, $client->id, $client->name, FriendlyDate::inUtc(now())));
                }
            }
        });
    }

    /** @return array<string, list<string>> */
    private function describeChange(OAuthClient $client): array
    {
        $before = $client->getOriginal('redirect_uris');

        return array_filter([
            'changed' => array_values(array_intersect_key(self::SETTINGS, $client->getDirty())),
            // The addresses themselves matter here: they decide where people's sign-ins go.
            'added' => array_values(array_diff($client->redirect_uris, $before)),
            'removed' => array_values(array_diff($before, $client->redirect_uris)),
        ]);
    }
}
