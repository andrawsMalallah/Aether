<?php

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Symfony\Component\HttpFoundation\Response;

/** Fortify's answer to a wrong second step, in Aether's words. */
class FailedTwoFactorResponse implements FailedTwoFactorLoginResponse
{
    public const WRONG_CODE = 'That code is not correct. Try the newest one in your app.';

    public const WRONG_RECOVERY_CODE = 'That recovery code is not correct or was already used.';

    public function toResponse($request): Response
    {
        [$field, $message] = $request->filled('recovery_code')
            ? ['recovery_code', self::WRONG_RECOVERY_CODE]
            : ['code', self::WRONG_CODE];

        if ($request->wantsJson()) {
            throw ValidationException::withMessages([$field => [$message]]);
        }

        return redirect()->route('two-factor.login')->withErrors([$field => $message]);
    }
}
