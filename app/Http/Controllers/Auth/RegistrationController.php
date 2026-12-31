<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RegistrationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/Register', ['open' => Setting::registrationOpen()]);
    }

    public function store(RegisterRequest $request, RegisterUser $action): RedirectResponse
    {
        if (! Setting::registrationOpen()) {
            // The page itself says that sign-ups are closed.
            return to_route('register');
        }

        $action->handle($request->validated());

        return to_route('login')->with('status', 'If this address is new, a verification link is on its way. Already have an account? Sign in or reset your password.');
    }
}
