<?php

namespace App\Http\Controllers\Setup;

use App\Actions\Account\FinishFirstSignIn;
use App\Enums\SetupStep;
use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\AccountSetupRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The first sign-in to an account that someone else made. */
class AccountSetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('update', $user);
        if ($user->nextSetupStep() !== SetupStep::Credentials) {
            return to_route('account.overview');
        }

        return Inertia::render('setup/Account', [
            'asksPassword' => $user->must_change_password,
            'asksEmail' => $user->must_change_email,
        ]);
    }

    public function store(AccountSetupRequest $request, FinishFirstSignIn $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($user, $request->validated('password'), $request->validated('email'), $request->session()->getId());
        $request->session()->regenerate();
        // They have just typed it, so setting up two-factor next does not ask again.
        $request->session()->put('auth.password_confirmed_at', now()->timestamp);

        return to_route($user->nextSetupStep()?->route() ?? 'account.overview')->with('status', 'Saved. Open the link we sent to your email address.');
    }
}
