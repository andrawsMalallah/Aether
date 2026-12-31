<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConfirmPasswordRequest;
use App\Http\Responses\IntendedResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class ConfirmPasswordController extends Controller
{
    public function show(Request $request): InertiaResponse
    {
        Gate::authorize('view', $request->user());

        return Inertia::render('auth/ConfirmPassword', [
            'validMinutes' => intdiv(config()->integer('auth.password_timeout'), 60),
        ]);
    }

    public function store(ConfirmPasswordRequest $request): Response
    {
        $request->session()->put('auth.password_confirmed_at', now()->timestamp);

        // A page that opens without a password means one of its actions was interrupted.
        $intended = redirect()->getIntendedUrl();
        if ($intended !== null && ! IntendedResponse::asksForPassword($intended)) {
            $request->session()->flash('status', 'Password confirmed. Nothing has changed yet: choose the action again to finish.');
        }

        return IntendedResponse::to(route('account.security'));
    }
}
