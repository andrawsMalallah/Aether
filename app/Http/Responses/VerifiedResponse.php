<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Symfony\Component\HttpFoundation\Response;

/** After the first address of an account was verified. */
class VerifiedResponse implements VerifyEmailResponse
{
    public function toResponse($request): Response
    {
        return IntendedResponse::toAppOr(route('account.overview'));
    }
}
