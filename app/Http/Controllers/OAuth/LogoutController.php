<?php

namespace App\Http\Controllers\OAuth;

use App\Actions\OAuth\ReadLogoutRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\OAuth\LogoutRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse;
use Symfony\Component\HttpFoundation\Response;

/** An app sends people here to sign out of Aether too (OpenID Connect RP-Initiated Logout). */
class LogoutController extends Controller
{
    public function open(LogoutRequest $request): RedirectResponse
    {
        return redirect()->route('passport.logout', $request->validated(), Response::HTTP_SEE_OTHER);
    }

    public function show(LogoutRequest $request, ReadLogoutRequest $action): Response
    {
        ['client' => $client, 'returnUrl' => $returnUrl] = $action->handle($request->validated());
        /** @var User|null $user */
        $user = $request->user();

        // Nothing left to ask.
        if ($user === null && $returnUrl !== null) {
            return redirect()->away($returnUrl);
        }

        // Any website can send someone here, so only that person's own answer signs them out.
        return Inertia::render('oauth/Logout', [
            'email' => $user?->email,
            'application' => $client?->publicName($returnUrl),
            'returnUrl' => $returnUrl,
            'addressRefused' => $returnUrl === null && $request->validated('post_logout_redirect_uri') !== null,
            // Sent along with the answer and checked again. The ID token has done its work here.
            'answer' => $returnUrl === null ? [] : [
                'client_id' => $client->id,
                'post_logout_redirect_uri' => $request->validated('post_logout_redirect_uri'),
                'state' => $request->validated('state'),
            ],
        ])->toResponse($request);
    }

    public function confirm(LogoutRequest $request, ReadLogoutRequest $action): Response
    {
        ['returnUrl' => $returnUrl] = $action->handle($request->validated());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $signedOut = app(LogoutResponse::class)->toResponse($request);

        return $returnUrl === null ? $signedOut : Inertia::location($returnUrl);
    }
}
