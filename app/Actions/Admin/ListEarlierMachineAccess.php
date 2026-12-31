<?php

namespace App\Actions\Admin;

use App\Enums\OAuthAppType;
use App\Models\OAuthClient;
use Illuminate\Support\Facades\Gate;

/** What a machine app could do before it was suspended or deleted. Approving it again replaces all of this. */
class ListEarlierMachineAccess
{
    /** @return array{scopes: list<string>, resources: list<array{id: string, name: string, selectable: bool}>} */
    public function handle(OAuthClient $application): array
    {
        Gate::authorize('approveMachine', $application);

        $resources = OAuthClient::query()->where('app_type', OAuthAppType::Web)->where('revoked', false)
            ->whereJsonContains('introspection_client_ids', $application->id)
            // One approval covers at most 20 APIs.
            ->orderBy('id')->limit(20)->get();

        return [
            'scopes' => array_values(array_intersect($application->allowed_scopes ?? [], config('oauth.machine_scopes'))),
            'resources' => $resources->map(fn (OAuthClient $resource): array => [
                'id' => $resource->id, 'name' => $resource->name, 'selectable' => Gate::allows('approveMachineResource', $resource),
            ])->values()->all(),
        ];
    }
}
