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
        'name' => 'name', 'homepage_url' => 'homepage', 'privacy_url' => 'privacy policy', 'redirect_uris' => 'return addresses',
        'post_logout_redirect_uris' => 'sign-out addresses',
        'allowed_scopes' => 'permissions', 'logo_path' => 'logo', 'first_party' => 'first-party mark',
        'verified_at' => 'verification',
    ];

    /** @param array{name: string, homepage_url?: string|null, privacy_url?: string|null, redirect_uris?: list<string>, post_logout_redirect_uris?: list<string>, scopes?: list<string>, logo?: UploadedFile|null} $data */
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
                $client->forceFill([
                    'redirect_uris' => $data['redirect_uris'] ?? [], 'allowed_scopes' => $data['scopes'] ?? [],
                    'privacy_url' => $data['privacy_url'] ?? null,
                    // No sign-in goes there, so these need no password and do not end the verification.
                    'post_logout_redirect_uris' => ($data['post_logout_redirect_uris'] ?? []) ?: null,
                ]);
            }
            $addressesChanged = $client->isDirty('redirect_uris');
            // Someone at an unlocked computer could otherwise send people's sign-ins to an address of their own.
            if ($addressesChanged && ! $passwordConfirmed) {
                throw ValidationException::withMessages(['current_password' => 'Enter your password to change the return addresses.'])
                    ->redirectTo(route('developer.apps.edit', $client));
            }
            // Otherwise whoever takes over the owner's account could use the trust to collect sign-ins.
            $permissionsAdded = array_diff($client->allowed_scopes ?? [], $client->getOriginal('allowed_scopes') ?? []) !== [];
            $firstPartyLost = $client->first_party && ($addressesChanged || $permissionsAdded);
            if ($firstPartyLost) {
                $client->first_party = false;
            }
            if (isset($data['logo'])) {
                $logoPath = $data['logo']->store('oauth-client-logos', PrivateStorage::name());
                abort_if($logoPath === false, 500, 'The logo could not be stored. Please try again.');
                // The weekly cleanup removes the previous logo; until then only the current one is served.
                $client->logo_path = $logoPath;
            }
            // The administrator vouched for exactly these.
            $verificationLost = $client->verified() && $client->isDirty(['name', 'logo_path', 'privacy_url', 'redirect_uris']);
            if ($verificationLost) {
                $client->verified_at = null;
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
                $changes = [
                    ...($addressesChanged ? [ApplicationChange::ReturnAddressesChanged] : []),
                    ...($verificationLost ? [ApplicationChange::VerificationLost] : []),
                    ...($firstPartyLost ? [ApplicationChange::FirstPartyLost] : []),
                ];
                $owner = $changes === [] ? null : User::find($client->owner_id);
                foreach ($changes as $change) {
                    $owner?->notify(new ApplicationSecurityChanged($change, $client->id, $client->name, FriendlyDate::inUtc(now())));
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
