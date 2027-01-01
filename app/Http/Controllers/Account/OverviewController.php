<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\ListConnectedApps;
use App\Http\Controllers\Controller;
use App\Http\Resources\AccountUserResource;
use App\Http\Resources\ConnectedAppResource;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request, ListConnectedApps $listConnectedApps): Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('view', $user);

        $applications = $user->is_admin ? null : $listConnectedApps->handle($user);
        $applications?->through(fn (Consent $consent): array => (new ConnectedAppResource($consent))->resolve($request));

        return Inertia::render('Overview', [
            'user' => (new AccountUserResource($user))->resolve($request),
            'connectedApps' => $applications === null ? null : [
                'items' => array_slice($applications->items(), 0, 5),
                'total' => $applications->total(),
            ],
        ]);
    }
}
