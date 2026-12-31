<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Developer\RegenerateApplicationSecret;
use App\Http\Controllers\Controller;
use App\Http\Requests\Developer\RegenerateApplicationSecretRequest;
use App\Models\OAuthClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class ApplicationCredentialsController extends Controller
{
    public function store(RegenerateApplicationSecretRequest $request, OAuthClient $application, RegenerateApplicationSecret $action): RedirectResponse
    {
        $leaked = $request->boolean('leaked');
        $client = $action->handle($application, stopOldSecret: $leaked);
        $request->session()->put('developer.credentials.'.$client->id, Crypt::encryptString($client->plainSecret));

        return to_route('developer.apps.show', $client)->with('status', $leaked ? 'Your new secret is ready. The old one no longer works.' : 'Your new secret is ready. The old one works for 24 more hours.')
            ->header('Cache-Control', 'no-store, private');
    }

    /** Hands a new secret to the application page exactly once. */
    public function reveal(Request $request, OAuthClient $application): JsonResponse
    {
        Gate::authorize('view', $application);
        $encryptedSecret = $request->session()->pull('developer.credentials.'.$application->id);
        $clientSecret = $application->confidential() && is_string($encryptedSecret) ? Crypt::decryptString($encryptedSecret) : null;

        // A stale handoff from another browser session must not show an obsolete secret.
        return response()->json(['clientSecret' => $clientSecret !== null && Hash::check($clientSecret, $application->secret) ? $clientSecret : null])
            ->header('Cache-Control', 'no-store, private');
    }
}
