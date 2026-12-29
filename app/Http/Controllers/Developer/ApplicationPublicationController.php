<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Developer\PublishApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Developer\PublishApplicationRequest;
use App\Models\OAuthClient;
use Illuminate\Http\RedirectResponse;

class ApplicationPublicationController extends Controller
{
    public function store(PublishApplicationRequest $request, OAuthClient $application, PublishApplication $action): RedirectResponse
    {
        $action->handle($application);

        return to_route('developer.apps.show', $application)->with('status', 'Your app is live. Everyone with a verified Aether account can now sign in.');
    }
}
