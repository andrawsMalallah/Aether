<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ChangeRegistration;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeRegistrationRequest;
use Illuminate\Http\RedirectResponse;

class RegistrationSwitchController extends Controller
{
    public function close(ChangeRegistrationRequest $request, ChangeRegistration $action): RedirectResponse
    {
        $action->handle(false);

        return to_route('admin.users.index')->with('status', 'Sign-ups are closed.');
    }

    public function open(ChangeRegistrationRequest $request, ChangeRegistration $action): RedirectResponse
    {
        $action->handle(true);

        return to_route('admin.users.index')->with('status', 'Sign-ups are open again.');
    }
}
