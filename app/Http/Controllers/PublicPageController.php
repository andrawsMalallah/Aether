<?php

namespace App\Http\Controllers;

use App\Services\OAuth\OidcMetadata;
use Inertia\Inertia;
use Inertia\Response;

/** The pages anyone can read. Search engines and link previews get their title and summary with the document. */
class PublicPageController extends Controller
{
    public function home(OidcMetadata $metadata): Response
    {
        // The same address apps are told to trust, so the home page cannot show a different one.
        return Inertia::render('Home', ['issuer' => $metadata->issuer()])->withViewData([
            'title' => 'Sign in once, stay in charge',
            'summary' => 'One Aether account opens every app that trusts it, and you can see and withdraw what each of them knows.',
        ]);
    }

    public function terms(): Response
    {
        return Inertia::render('legal/Terms')->withViewData([
            'title' => 'Terms of service',
            'summary' => 'The rules for using Aether, for people and for developers.',
        ]);
    }

    public function privacy(): Response
    {
        return Inertia::render('legal/Privacy')->withViewData([
            'title' => 'Privacy policy',
            'summary' => 'What Aether stores about you, why, for how long, and who receives it.',
        ]);
    }

    public function report(): Response
    {
        return Inertia::render('legal/Report')->withViewData([
            'title' => 'Report a problem',
            'summary' => 'How to report an app that looks wrong, or a security problem in Aether.',
        ]);
    }
}
