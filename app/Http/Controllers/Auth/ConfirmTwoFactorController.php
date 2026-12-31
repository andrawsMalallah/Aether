<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\PassTwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConfirmTwoFactorRequest;
use App\Http\Responses\FailedTwoFactorResponse;
use App\Http\Responses\IntendedResponse;
use App\Models\User;
use App\Services\Authentication\TwoFactorProof;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/** Asks for a two-factor code in a session that began without one. Administration needs it. */
class ConfirmTwoFactorController extends Controller
{
    public function show(Request $request): InertiaResponse|Response
    {
        Gate::authorize('view', $request->user());
        /** @var User $user */
        $user = $request->user();

        return match (true) {
            ! $user->hasEnabledTwoFactorAuthentication() => to_route('account.security'),
            TwoFactorProof::exists($request->session(), $user) => IntendedResponse::to(route('admin.users.index')),
            default => Inertia::render('auth/ConfirmTwoFactor'),
        };
    }

    public function store(ConfirmTwoFactorRequest $request, PassTwoFactor $action): Response
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return to_route('account.security');
        }
        $recoveryCode = $request->validated('recovery_code');
        if (! $action->handle($user, $request->validated('code'), $recoveryCode)) {
            [$field, $message] = $recoveryCode !== null
                ? ['recovery_code', FailedTwoFactorResponse::WRONG_RECOVERY_CODE] : ['code', FailedTwoFactorResponse::WRONG_CODE];

            // Returned, not thrown: the record of the failed attempt must stay.
            return to_route('account.two-factor.check')->withErrors([$field => $message]);
        }
        $request->session()->regenerate();

        return IntendedResponse::to(route('admin.users.index'));
    }
}
