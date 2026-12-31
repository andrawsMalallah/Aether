<?php

namespace App\Http\Responses;

use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class SignedOutResponse implements LogoutResponse
{
    public function toResponse($request): Response
    {
        // The browser cannot read the signed-in pages in its history any more.
        Inertia::clearHistory();

        return redirect(Fortify::redirects('logout', '/'));
    }
}
