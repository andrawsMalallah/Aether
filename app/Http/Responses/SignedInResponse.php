<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\RedirectAsIntended;
use Symfony\Component\HttpFoundation\Response;

class SignedInResponse extends RedirectAsIntended implements LoginResponse, TwoFactorLoginResponse
{
    public function __construct(string $name = 'login')
    {
        parent::__construct($name);
    }

    public function toResponse($request): Response
    {
        return IntendedResponse::to(Fortify::redirects($this->name));
    }
}
