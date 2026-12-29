<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ConfirmPasswordRequest;
use App\Http\Requests\Account\TwoFactorSettingsRequest;
use App\Http\Responses\IntendedResponse;
use App\Models\User;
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
use Symfony\Component\HttpFoundation\Response;

class SecurityController extends Controller
{
    public function show(Request $request): InertiaResponse
    {
        Gate::authorize('view', $request->user());
        /** @var User $user */
        $user = $request->user();
        $twoFactorEnabled = $user->hasEnabledTwoFactorAuthentication();

        // The page fetches the secrets itself, see reveal(): a prop would be saved in the browser's history.
        return Inertia::render('account/Security', [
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

    public function passwordForm(Request $request): InertiaResponse
    {
        Gate::authorize('view', $request->user());

        return Inertia::render('auth/ConfirmPassword', [
            'validMinutes' => intdiv(config()->integer('auth.password_timeout'), 60),
        ]);
    }

    public function confirmPassword(ConfirmPasswordRequest $request): Response
    {
        $request->session()->put('auth.password_confirmed_at', now()->timestamp);

        // A page that opens without a password means one of its actions was interrupted.
        $intended = redirect()->getIntendedUrl();
        if ($intended !== null && ! IntendedResponse::asksForPassword($intended)) {
            $request->session()->flash('status', 'Password confirmed. Nothing has changed yet: choose the action again to finish.');
        }

        return IntendedResponse::to(route('account.security'));
    }

    public function enable(TwoFactorSettingsRequest $request, EnableTwoFactorAuthentication $enable): RedirectResponse
    {
        $enable($request->user());

        return to_route('account.security')->with('status', 'Scan the QR code, then enter a code to finish setup.');
    }

    public function confirm(TwoFactorSettingsRequest $request, ConfirmTwoFactorAuthentication $confirm): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->hasEnabledTwoFactorAuthentication(), 409);
        try {
            DB::transaction(fn () => $confirm($user, $request->validated('code')));
        } catch (ValidationException $exception) {
            // Our shared field components use the default error bag.
            throw $exception->errorBag('default')->redirectTo(route('account.security'));
        }

        $request->session()->put('show_recovery_codes', true);

        return to_route('account.security')->with('status', 'Two-factor authentication is enabled. Save your recovery codes.');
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
