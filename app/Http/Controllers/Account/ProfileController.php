<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\ChangePassword;
use App\Actions\Account\ConfirmEmailChange;
use App\Actions\Account\RemoveAvatar;
use App\Actions\Account\RequestEmailChange;
use App\Actions\Account\UpdateProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangeEmailRequest;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\RemoveAvatarRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\AccountUserResource;
use App\Http\Responses\IntendedResponse;
use App\Models\User;
use App\Services\PrivateStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        Gate::authorize('view', $request->user());

        return Inertia::render('settings/Profile', ['user' => (new AccountUserResource($request->user()))->resolve($request)]);
    }

    public function update(UpdateProfileRequest $request, UpdateProfile $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($user, $request->validated());

        return to_route('account.profile')->with('status', 'Your profile has been updated.');
    }

    public function removeAvatar(RemoveAvatarRequest $request, RemoveAvatar $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($user);

        return to_route('account.profile')->with('status', 'Your photo has been removed.');
    }

    public function password(ChangePasswordRequest $request, ChangePassword $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $disconnectApps = $request->boolean('disconnect_apps');
        $action->handle($user, $request->validated('password'), $request->session()->getId(), $disconnectApps);
        $request->session()->regenerate();

        return to_route('account.profile')->with('status', $disconnectApps
            ? 'Your password has been changed. Other sessions have been signed out and your apps disconnected.'
            : 'Your password has been changed. Other sessions have been signed out.');
    }

    public function email(ChangeEmailRequest $request, RequestEmailChange $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($user, $request->validated('email'));

        // The account is locked until then, see RequireFinishedSetup.
        return to_route('verification.notice')->with('status', 'Open the link we sent to your new address to finish the change.');
    }

    public function verifyEmail(Request $request, User $user, string $hash, ConfirmEmailChange $action): HttpResponse
    {
        Gate::authorize('update', $user);
        $isNewAccount = ! $user->hasVerifiedEmail();
        $action->handle($user, $hash, $request->session()->getId());

        $request->session()->flash('status', 'Your new email address has been confirmed. Other sessions have been signed out.');

        return $isNewAccount ? IntendedResponse::toAppOr(route('account.overview')) : IntendedResponse::to(route('account.profile'));
    }

    public function avatar(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('view', $user);
        abort_unless($user->avatar_path !== null && PrivateStorage::disk()->exists($user->avatar_path), 404);

        return PrivateStorage::response($user->avatar_path, PrivateStorage::disk()->mimeType($user->avatar_path) ?: 'application/octet-stream', ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
