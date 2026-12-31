<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ChangeAdministrator;
use App\Actions\Admin\RequirePasswordReset;
use App\Actions\Admin\RestoreUser;
use App\Actions\Admin\SignOutUser;
use App\Actions\Admin\SuspendUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmUserActionRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class UserAccessController extends Controller
{
    public function suspend(ConfirmUserActionRequest $request, User $user, SuspendUser $action): RedirectResponse
    {
        $action->handle($user);

        return $this->back($user, 'Account suspended. This person and their apps no longer have access.');
    }

    public function restore(ConfirmUserActionRequest $request, User $user, RestoreUser $action): RedirectResponse
    {
        $action->handle($user);

        return $this->back($user, 'Account restored. This person can sign in again.');
    }

    public function signOut(ConfirmUserActionRequest $request, User $user, SignOutUser $action): RedirectResponse
    {
        $action->handle($user);

        return $this->back($user, 'This person is signed out everywhere.');
    }

    public function requirePasswordReset(ConfirmUserActionRequest $request, User $user, RequirePasswordReset $action): RedirectResponse
    {
        $action->handle($user);

        return $this->back($user, 'The old password no longer works. A reset link is on its way to this person.');
    }

    public function addAdministrator(ConfirmUserActionRequest $request, User $user, ChangeAdministrator $action): RedirectResponse
    {
        $action->handle($user, true);

        return $this->back($user, 'This person is now an administrator.');
    }

    public function removeAdministrator(ConfirmUserActionRequest $request, User $user, ChangeAdministrator $action): RedirectResponse
    {
        $action->handle($user, false);

        return $this->back($user, 'This person is no longer an administrator.');
    }

    /** To the list as it was, with its page and filters, or to the page of the person. */
    private function back(User $user, string $status): RedirectResponse
    {
        return redirect()->back(fallback: route('admin.users.show', $user))->with('status', $status);
    }
}
