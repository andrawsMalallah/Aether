<?php

namespace App\Http\Controllers;

use App\Http\Requests\AetherExampleCallbackRequest;
use App\Jobs\RevokeAetherExampleToken;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Throwable;

class AetherExampleController extends Controller
{
    public function show(Request $request): View
    {
        $identity = $request->session()->get('aether_example');
        if (! is_array($identity) || ($identity['expires_at'] ?? 0) <= time()) {
            $request->session()->forget('aether_example');
            $identity = null;
        }

        return view('aether-example', ['identity' => $identity]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        $request->session()->put('aether_attempt_expires', time() + 300);
        try {
            return Socialite::driver('oidc_aether')->redirect();
        } catch (Throwable) {
            $request->session()->forget(['state', 'code_verifier', 'openidconnect_nonce', 'aether_attempt_expires']);

            return redirect('/aether-example')->withErrors(['login' => 'Sign-in is unavailable. Please try again.']);
        }
    }

    public function callback(AetherExampleCallbackRequest $request): RedirectResponse
    {
        try {
            $expiresAt = $request->session()->pull('aether_attempt_expires', 0);
            if ($request->filled('error') || $expiresAt <= time()) {
                throw new RuntimeException('Sign-in was not completed.');
            }

            $identity = Socialite::driver('oidc_aether')->user();
            $claims = $identity->getRaw();
            $issuer = config('oidc.connections.aether.base_url');
            $subject = $claims['sub'] ?? null;
            if (($claims['iss'] ?? null) !== $issuer || ! is_string($subject) || $subject === '' || strlen($subject) > 255) {
                throw new RuntimeException('Identity verification failed.');
            }

            // Explicit dispatch queues now; a queue failure must not establish a session.
            app(Dispatcher::class)->dispatch(new RevokeAetherExampleToken($identity->token));
            $request->session()->regenerate();
            $request->session()->put('aether_example', [
                'issuer' => $issuer,
                'subject' => $subject,
                'expires_at' => time() + 900,
            ]);
        } catch (Throwable) {
            $request->session()->forget('aether_example');

            return redirect('/aether-example')->withErrors(['login' => 'Sign-in was not completed. Please try again.']);
        } finally {
            $request->session()->forget(['state', 'code_verifier', 'openidconnect_nonce', 'aether_attempt_expires']);
        }

        return redirect('/aether-example');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/aether-example');
    }
}
