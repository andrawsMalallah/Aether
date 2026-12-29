<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Developer\DeleteApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Developer\DeleteApplicationRequest;
use App\Models\OAuthClient;
use Illuminate\Http\RedirectResponse;

class ApplicationDeletionController extends Controller
{
    public function store(DeleteApplicationRequest $request, OAuthClient $application, DeleteApplication $action): RedirectResponse
    {
        $action->handle($application);
        $request->session()->forget('developer.credentials.'.$application->id);

        return to_route('developer.apps.index')->with('status', 'Deleted. It no longer has access to Aether.')
            ->header('Cache-Control', 'private, no-store');
    }
}
