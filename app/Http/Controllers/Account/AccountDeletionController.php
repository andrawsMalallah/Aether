<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\CancelAccountDeletion;
use App\Actions\Account\RequestAccountDeletion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\CancelAccountDeletionRequest;
use App\Http\Requests\Account\RequestAccountDeletionRequest;
use App\Http\Resources\AccountDeletionResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AccountDeletionController extends Controller
{
    public function show(Request $request): InertiaResponse|RedirectResponse
    {
        Gate::authorize('view', $request->user());
        // Administrators cannot delete their account; the button on that page explains it in a dialog.
        if ($request->user()->is_admin) {
            return to_route('account.export.index');
        }

        return Inertia::render('security/Deletion', [
            'email' => $request->user()->email,
        ]);
    }

    public function store(RequestAccountDeletionRequest $request, RequestAccountDeletion $action): RedirectResponse
    {
        $action->handle($request->user());

        return $this->signOut($request, 'Deletion requested. To cancel, sign in within '.RequestAccountDeletion::DAYS_TO_CANCEL.' days and choose “Cancel account deletion”.');
    }

    public function pending(Request $request): InertiaResponse
    {
        Gate::authorize('cancelDeletion', $request->user());

        return Inertia::render('security/DeletionPending', ['deletion' => (new AccountDeletionResource($request->user()))->resolve($request)]);
    }

    public function cancel(CancelAccountDeletionRequest $request, CancelAccountDeletion $action): RedirectResponse
    {
        $action->handle($request);

        return $this->signOut($request, 'Account deletion cancelled. Sign in, then connect your apps again.');
    }

    /** The sign-in page also makes the signed-in pages in the browser's history unreadable. */
    private function signOut(Request $request, string $status): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', $status)->header('Cache-Control', 'no-store, private');
    }
}
