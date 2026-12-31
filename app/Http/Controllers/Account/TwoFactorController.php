<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\TwoFactorSettingsRequest;
use App\Http\Responses\FailedTwoFactorResponse;
use App\Models\User;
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
            'setupPending' => ! $twoFactorEnabled && $user->two_factor_secret !== null,
            'recoveryCodesReady' => $twoFactorEnabled && $request->session()->get('show_recovery_codes', false),
        ]);
    }

    /** The setup details while setup is unfinished, or new recovery codes exactly once. */
    public function reveal(TwoFactorSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // Consume a display flag rather than copying recovery credentials into the session.
        $showsRecoveryCodes = $request->session()->pull('show_recovery_codes', false);

        return response()->json(match (true) {
            $user->hasEnabledTwoFactorAuthentication() => ['recoveryCodes' => $showsRecoveryCodes ? $user->recoveryCodes() : []],
            $user->two_factor_secret !== null => ['setup' => [
                'qrSvg' => $user->twoFactorQrCodeSvg(),
                'key' => Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
            ]],
            default => [],
        })->header('Cache-Control', 'no-store, private');
    }

    public function enable(TwoFactorSettingsRequest $request, EnableTwoFactorAuthentication $enable): RedirectResponse
    {
        $enable($request->user());

        return to_route('account.security')->with('status', 'Scan the QR code, then enter a code to finish setup.');
    }

    public function confirm(TwoFactorSettingsRequest $request, ConfirmTwoFactorAuthentication $confirm, SignOutOtherSessions $signOut): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->hasEnabledTwoFactorAuthentication(), 409);
        try {
            DB::transaction(function () use ($confirm, $signOut, $user, $request): void {
                $confirm($user, $request->validated('code'));
                // They began without a second step, which may be the reason to turn it on.
                $signOut->handle($user, $request->session()->getId());
            });
        } catch (ValidationException) {
            // Said in Aether's words, in the default error bag that the shared field components read.
            throw ValidationException::withMessages(['code' => FailedTwoFactorResponse::WRONG_CODE])->redirectTo(route('account.security'));
        }

        $request->session()->put('show_recovery_codes', true);

        return to_route('account.security')->with('status', 'Two-factor authentication is enabled and other sessions have been signed out. Save your recovery codes.');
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

        return to_route('account.security')->with('status', 'Two-factor authentication is disabled.');
    }
}
