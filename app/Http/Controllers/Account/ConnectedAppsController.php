<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\DisconnectApp;
use App\Actions\Account\ListConnectedApps;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\DisconnectAppRequest;
use App\Http\Requests\Account\ListConnectedAppsRequest;
use App\Http\Resources\ConnectedAppResource;
use App\Models\Consent;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ConnectedAppsController extends Controller
{
    public function index(ListConnectedAppsRequest $request, ListConnectedApps $action): Response
    {
        $applications = $action->handle($request->user());
        $applications->through(fn (Consent $consent): array => (new ConnectedAppResource($consent))->resolve($request));

        return Inertia::render('security/ConnectedApps', compact('applications'));
    }

    public function disconnect(DisconnectAppRequest $request, Consent $consent, DisconnectApp $action): RedirectResponse
    {
        $action->handle($request->user(), $consent);

        return to_route('account.connected-apps.index')->with('status', 'App disconnected. You may still be signed in inside the app itself.')->header('Cache-Control', 'no-store, private');
    }
}
