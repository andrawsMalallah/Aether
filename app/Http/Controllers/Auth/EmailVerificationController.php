<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Account\CancelEmailChange;
use App\Actions\Account\RequestEmailChange;
use App\Actions\Account\ResendEmailVerification;
use App\Enums\SetupStep;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CorrectEmailRequest;
use App\Http\Responses\IntendedResponse;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page for an address that waits to be verified: a first one, or a new one. It replaces Fortify's own
 * controllers, which look only at the first address and would send someone with a waiting change away again.
 */
class EmailVerificationController extends Controller
{
    public function show(Request $request): InertiaResponse|Response
    {
        $user = $this->account($request);
        if ($user->nextSetupStep() !== SetupStep::VerifyEmail) {
            return IntendedResponse::toAppOr(route('account.overview'));
        }

        return Inertia::render('auth/VerifyEmail', [
            'address' => $user->pending_email ?? $user->email,
            'canCancel' => $user->pending_email !== null,
        ]);
    }

    public function send(Request $request, ResendEmailVerification $action): Response
    {
        $user = $this->account($request);
        // They may have opened the link in another tab.
        if ($user->nextSetupStep() !== SetupStep::VerifyEmail) {
            return IntendedResponse::toAppOr(route('account.overview'));
        }
        $action->handle($user);

        return to_route('verification.notice')->with('status', 'A new verification link is on its way.');
    }

    public function update(CorrectEmailRequest $request, RequestEmailChange $action): RedirectResponse
    {
        $action->handle($this->account($request), $request->validated('email'));

        return to_route('verification.notice')->with('status', 'Address corrected. Open the link we sent to it.');
    }

    public function cancel(Request $request, CancelEmailChange $action): RedirectResponse
    {
        $user = $this->account($request);
        $action->handle($user);

        return to_route($user->nextSetupStep()?->route() ?? 'account.profile')->with('status', 'Email change cancelled.');
    }

    private function account(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('update', $user);

        return $user;
    }
}
