<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResetUserPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function request(ForgotPasswordRequest $request): RedirectResponse
    {
        Password::broker()->sendResetLink([
            ...$request->validated(),
            // Laravel drops every key that contains "password", so this one cannot be named after the column.
            'finished' => User::mayResetPassword(...),
            // A suspended person is not found, so they get the same answer as an unknown address.
            'suspended_at' => fn (Builder $query): Builder => $query->whereNull('suspended_at'),
            // Once the time to cancel a deletion is over, a new password would be of no use.
            'deletion_due_at' => fn (Builder $query): Builder => $query->where(
                fn (Builder $due): Builder => $due->whereNull('deletion_due_at')->orWhere('deletion_due_at', '>', now()),
            ),
        ]);

        return back()->with('status', 'If an account matches this address, a password reset link will arrive shortly.');
    }

    public function reset(ResetPasswordRequest $request, ResetUserPassword $action): RedirectResponse
    {
        $status = $action->handle($request->validated());
        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or has expired. Request a new link.']);
        }

        return to_route('login')->with('status', 'Your password has been reset and your apps are disconnected. Sign in with your new password.');
    }
}
