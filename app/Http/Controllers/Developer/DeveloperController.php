<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Developer\EnableDeveloper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Developer\EnableDeveloperRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DeveloperController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('enableDeveloper', $user);
        if ($user->is_developer) {
            return to_route('developer.apps.index');
        }

        return Inertia::render('developer/Start');
    }

    public function enable(EnableDeveloperRequest $request, EnableDeveloper $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($user);

        return to_route('developer.apps.index')->with('status', 'Developer access is ready.');
    }
}
