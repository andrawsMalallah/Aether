<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Developer\DeleteApplication;
use App\Actions\Developer\UndeleteApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Developer\DeleteApplicationRequest;
use App\Http\Requests\Developer\UndeleteApplicationRequest;
use App\Models\OAuthClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;

class ApplicationDeletionController extends Controller
{
    public function store(DeleteApplicationRequest $request, OAuthClient $application, DeleteApplication $action): RedirectResponse
    {
        $action->handle($application);
        $request->session()->forget('developer.credentials.'.$application->id);

        return to_route('developer.apps.index')->with('status', 'Deleted. It no longer has access to Aether.')
            ->header('Cache-Control', 'private, no-store');
    }

    public function undo(UndeleteApplicationRequest $request, OAuthClient $application, UndeleteApplication $action): RedirectResponse
    {
        $client = $action->handle($application);
        if ($client->confidential()) {
            // The page fetches it once: see ApplicationCredentialsController::reveal().
            $request->session()->put('developer.credentials.'.$client->id, Crypt::encryptString($client->plainSecret));
        }

        return to_route('developer.apps.show', $client)->with('status', $client->confidential() ? 'Your app is restored. It has a new client secret.' : 'Your app is restored.')
            ->header('Cache-Control', 'private, no-store');
    }
}
