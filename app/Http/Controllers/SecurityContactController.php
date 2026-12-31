<?php

namespace App\Http\Controllers;

use App\Services\OAuth\OidcMetadata;
use Illuminate\Http\Response;

/** The standard file (RFC 9116) in which security researchers look for an address to write to. */
class SecurityContactController extends Controller
{
    public function __invoke(OidcMetadata $metadata): Response
    {
        $email = config('app.contact_email');
        abort_if(blank($email), 404);

        return response(implode("\n", [
            'Contact: mailto:'.$email,
            // The standard asks for a date less than a year away, after which nobody should rely on the file.
            'Expires: '.now()->utc()->addMonths(6)->startOfDay()->format('Y-m-d\TH:i:s\Z'),
            'Preferred-Languages: en',
            'Canonical: '.$metadata->issuer().'/.well-known/security.txt',
            'Policy: '.$metadata->issuer().'/report',
        ])."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
