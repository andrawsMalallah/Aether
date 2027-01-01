<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\ConfirmTwoFactorReplacement;
use App\Actions\Account\StartTwoFactorReplacement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\TwoFactorSettingsRequest;
use App\Http\Responses\FailedTwoFactorResponse;
use App\Models\User;
use App\Services\Authentication\TwoFactorProof;
use App\Services\SignOutOtherSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;

class TwoFactorController extends Controller
{
    public function show(Request $request): InertiaResponse
    {
        Gate::authorize('view', $request->user());
        /** @var User $user */
        $user = $request->user();
        $twoFactorEnabled = $user->hasEnabledTwoFactorAuthentication();

        // The page fetches the secrets itself, see reveal(): a prop would be saved in the browser's history.
        return Inertia::render('security/TwoFactor', [
            'twoFactorEnabled' => $twoFactorEnabled,
            // Another phone that waits for its code is shown only to who used the old one in this session.
            'setupPending' => $twoFactorEnabled
                ? $user->two_factor_replacement_secret !== null && TwoFactorProof::exists($request->session(), $user)
                : $user->two_factor_secret !== null,
            'recoveryCodesReady' => $twoFactorEnabled && $request->session()->get('show_recovery_codes', false),
            'mustKeepTwoFactor' => $user->is_admin,
        ]);
    }

    /** The setup details while setup is unfinished, or new recovery codes exactly once. */
    public function reveal(TwoFactorSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // Consume a display flag rather than copying recovery credentials into the session.
        $showsRecoveryCodes = $request->session()->pull('show_recovery_codes', false);

        $enabled = $user->hasEnabledTwoFactorAuthentication();
        $waitingSecret = $enabled ? $user->two_factor_replacement_secret : $user->two_factor_secret;

        return response()->json([
            ...($enabled ? ['recoveryCodes' => $showsRecoveryCodes ? $user->recoveryCodes() : []] : []),
            ...($waitingSecret !== null ? ['setup' => [
                // Fortify draws the code of the account's own secret, so a copy carries the waiting one.
                'qrSvg' => (clone $user)->forceFill(['two_factor_secret' => $waitingSecret])->twoFactorQrCodeSvg(),
                'key' => Fortify::currentEncrypter()->decrypt($waitingSecret),
            ]] : []),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function enable(TwoFactorSettingsRequest $request, EnableTwoFactorAuthentication $enable): RedirectResponse
    {
        $enable($request->user());

        return redirect($request->page())->with('status', 'Scan the QR code, then enter a code to finish setup.');
    }

    public function confirm(TwoFactorSettingsRequest $request, ConfirmTwoFactorAuthentication $confirm, SignOutOtherSessions $signOut): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->hasEnabledTwoFactorAuthentication(), 409);
        $page = $request->page();
        try {
            DB::transaction(function () use ($confirm, $signOut, $user, $request): void {
                $confirm($user, $request->validated('code'));
                // They began without a second step, which may be the reason to turn it on.
                $signOut->handle($user, $request->session()->getId());
            });
        } catch (ValidationException) {
            // Said in Aether's words, in the default error bag that the shared field components read.
            throw ValidationException::withMessages(['code' => FailedTwoFactorResponse::WRONG_CODE])->redirectTo($page);
        }

        $request->session()->put('show_recovery_codes', true);

        return redirect($page)->with('status', 'Two-factor authentication is enabled and other sessions have been signed out. Save your recovery codes.');
    }

    public function regenerate(TwoFactorSettingsRequest $request, GenerateNewRecoveryCodes $generate): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasEnabledTwoFactorAuthentication(), 409);
        DB::transaction(fn () => $generate($user));
        $request->session()->put('show_recovery_codes', true);

        return to_route('account.security')->with('status', 'New recovery codes generated. Your previous codes no longer work.');
    }

    public function disable(TwoFactorSettingsRequest $request, DisableTwoFactorAuthentication $disable): RedirectResponse
    {
        DB::transaction(fn () => $disable($request->user()));
        $request->session()->forget('show_recovery_codes');

        return redirect($request->page())->with('status', 'Two-factor authentication is disabled.');
    }

    public function startReplacement(TwoFactorSettingsRequest $request, StartTwoFactorReplacement $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($user);

        return to_route('account.security')->with('status', 'Scan the QR code with your other phone. The old one works until you confirm.');
    }

    public function confirmReplacement(TwoFactorSettingsRequest $request, ConfirmTwoFactorReplacement $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->two_factor_replacement_secret === null, 409);
        if (! $action->handle($user, $request->validated('code'), $request->session()->getId())) {
            throw ValidationException::withMessages(['code' => FailedTwoFactorResponse::WRONG_CODE])->redirectTo(route('account.security'));
        }
        $request->session()->put('show_recovery_codes', true);

        return to_route('account.security')->with('status', 'Your other phone is in use and other sessions have been signed out. Save your new recovery codes.');
    }

    public function cancelReplacement(TwoFactorSettingsRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['two_factor_replacement_secret' => null])->save();

        return to_route('account.security')->with('status', 'Nothing was changed. Your old phone still works.');
    }
}
