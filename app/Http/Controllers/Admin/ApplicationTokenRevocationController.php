<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\RevokeApplicationTokens;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RevokeApplicationTokensRequest;
use App\Models\OAuthClient;
use Illuminate\Http\RedirectResponse;

class ApplicationTokenRevocationController extends Controller
{
    public function store(RevokeApplicationTokensRequest $request, OAuthClient $application, RevokeApplicationTokens $action): RedirectResponse
    {
        $action->handle($application);

        // The list and the application page both offer this, so return to whichever asked.
        return redirect()->back(fallback: route('admin.apps.show', $application))->with('status', 'Tokens revoked. The application can still request new ones.');
    }
}
