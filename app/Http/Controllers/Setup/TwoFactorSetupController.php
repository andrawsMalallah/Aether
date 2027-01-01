<?php

namespace App\Http\Controllers\Setup;

use App\Enums\SetupStep;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/** An administrator sets up two-factor before anything else. TwoFactorController does the work. */
class TwoFactorSetupController extends Controller
{
    public function show(Request $request): InertiaResponse|Response
    {
        Gate::authorize('view', $request->user());
        /** @var User $user */
        $user = $request->user();
        $waits = $user->nextSetupStep() === SetupStep::TwoFactor;
        $codesReady = ! $waits && $user->is_admin && $request->session()->get('show_recovery_codes', false);

        if (! $waits && ! $codesReady) {
            // A new administrator starts at Overview, whatever page they asked for before the setup.
            return redirect()->route('account.overview');
        }

        return Inertia::render('setup/TwoFactor', [
            'twoFactorEnabled' => ! $waits,
            'setupPending' => $waits && $user->two_factor_secret !== null,
            'recoveryCodesReady' => $codesReady,
        ]);
    }
}
