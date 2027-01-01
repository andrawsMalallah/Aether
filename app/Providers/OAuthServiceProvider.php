<?php

namespace App\Providers;

use App\Http\Controllers\OAuth\AuthorizationController;
use App\Models\OAuthClient;
use App\Services\OAuth;
use DateInterval;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Passport\Bridge;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\ResourceServer;
use Symfony\Component\HttpFoundation\Response;

class OAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Expose only the approved protocol routes, never Passport's default CRUD endpoints.
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;
        Passport::$passwordGrantEnabled = false;
        Passport::$implicitGrantEnabled = false;
        Passport::useAuthorizationServerResponseType(new OAuth\OidcTokenResponse);
        $this->app->scoped(OAuth\TokenContext::class);
        $this->app->singleton(ClientRepository::class, OAuth\ClientRepository::class);
        $this->app->bind(Bridge\ClientRepository::class, OAuth\BridgeClientRepository::class);
        $this->app->bind(Bridge\ScopeRepository::class, OAuth\ScopeRepository::class);
        $this->app->bind(Bridge\AccessTokenRepository::class, OAuth\AccessTokenRepository::class);
        $this->app->bind(Bridge\AuthCodeRepository::class, OAuth\AuthCodeRepository::class);
        $this->app->bind(Bridge\RefreshTokenRepository::class, OAuth\RefreshTokenRepository::class);
        Passport::encryptTokensUsing(fn (Encrypter $encrypter): string => app(OAuth\PayloadEncryptionKey::class)->resolve($encrypter));
        $this->app->beforeResolving(AuthorizationServer::class, function (): void {
            // Validate the complete active pair/ring before Passport can issue even a
            // non-OIDC token; a bad public/private pairing must fail closed.
            app(OAuth\OidcKeys::class)->publicKeys();
        });
        $this->app->singleton(ResourceServer::class, function (): ResourceServer {
            $keys = app(OAuth\OidcKeys::class);
            $repository = app(Bridge\AccessTokenRepository::class);

            return new ResourceServer($repository, new CryptKey($keys->publicKey()->contents(), null, false),
                new OAuth\TrustedBearerTokenValidator($repository, $keys));
        });
        $this->app->when(AuthorizationController::class)->needs(StatefulGuard::class)->give(fn () => Auth::guard('web'));
        $this->app->extend(AuthorizationServer::class, function (AuthorizationServer $server): AuthorizationServer {
            $grant = new OAuth\AuthorizationCodeGrant(app(Bridge\AuthCodeRepository::class), app(Bridge\RefreshTokenRepository::class), new DateInterval('PT1M'));
            // The lifetimes set in boot(), which has run by the time this server is needed.
            $grant->setRefreshTokenTTL(Passport::refreshTokensExpireIn());
            $server->enableGrantType($grant, Passport::tokensExpireIn());
            $server->revokeRefreshTokens(true);

            return $server;
        });
    }

    public function boot(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard === 'web' && request()->hasSession()) {
                /** @var SessionGuard $guard */
                $guard = Auth::guard('web');
                request()->session()->put('oidc', [
                    'auth_time' => now()->timestamp, 'user_id' => (string) $event->user->getAuthIdentifier(),
                    // The browser was remembered: the session began now, but nobody entered a password.
                    'remembered' => $guard->viaRemember(),
                ]);
            }
        });
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->forget('oidc');
            }
        });
        RateLimiter::for('oidc-userinfo', fn (Request $request): array => [
            // A fingerprint identifies the rate bucket without retaining the bearer credential.
            Limit::perMinute(120)->by('oidc-userinfo:token:'.hash('sha256', $request->bearerToken() ?? 'guest:'.$request->ip())),
            Limit::perMinute(240)->by('oidc-userinfo:ip:'.$request->ip()),
        ]);
        Passport::useClientModel(OAuthClient::class);
        Passport::useAccessTokenEntity(OAuth\AccessToken::class);
        Passport::authorizationView(fn (array $parameters): Response => Inertia::render('oauth/Consent', [
            'application' => [
                'name' => $parameters['client']->publicName($parameters['request']->query('redirect_uri')),
                'logo_url' => $parameters['client']->publicLogoUrl(),
                // Where this person is sent next. Passport has already matched it with the addresses of the app.
                'address' => $parameters['client']->webAddress($parameters['request']->query('redirect_uri')),
                'verified' => $parameters['client']->verified(),
                'privacy_url' => $parameters['client']->publicPrivacyUrl(),
            ],
            'email' => $parameters['user']->email,
            'switchAccountUrl' => $this->switchAccountUrl($parameters['request']),
            'permissions' => array_column($parameters['scopes'], 'description'),
            // Works once, and only in this browser session.
            'authToken' => $parameters['authToken'],
        ])->toResponse(request()));
        Passport::tokensCan(config('oauth.scopes'));
        Passport::tokensExpireIn(new DateInterval('PT1H'));
        Passport::refreshTokensExpireIn(new DateInterval('P30D'));
        Passport::setDefaultScope([]);
        RateLimiter::for('oauth-authorize', fn (Request $request): Limit => Limit::perMinute(30)->by('oauth-authorize:'.$request->session()->getId()));
        // Counted apart from sign-ins: one page of connected apps loads up to twelve logos.
        RateLimiter::for('client-logos', fn (Request $request): Limit => Limit::perMinute(240)->by('client-logos:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('oauth-logout', fn (Request $request): Limit => $request->hasSession()
            ? Limit::perMinute(30)->by('oauth-logout:'.$request->session()->getId())
            : Limit::perMinute(240)->by('oauth-logout:ip:'.$request->ip()));
        foreach (['oauth-token', 'oauth-revoke', 'oauth-introspect'] as $limiter) {
            RateLimiter::for($limiter, function (Request $request) use ($limiter): array {
                $clientId = $request->input('client_id', $request->getUser());
                // The client ID is public, so it never counts alone: a stranger could use up the limit of any app.
                $sender = $request->ip();
                $client = (is_string($clientId) ? $clientId : 'invalid').':'.$sender;
                // A wrong secret or an unknown app gets 401. People can send an app made-up codes, and
                // the app passes those on, so a 400 must not count here.
                $refused = fn (Response $response): bool => $response->getStatusCode() === 401;
                $requests = (int) config('oauth.requests_per_minute');

                return [
                    Limit::perMinute(60)->by($limiter.':refused:client:'.$client)->after($refused),
                    Limit::perMinute(120)->by($limiter.':refused:sender:'.$sender)->after($refused),
                    Limit::perMinute($requests)->by($limiter.':client:'.$client),
                    Limit::perMinute($requests * 2)->by($limiter.':sender:'.$sender),
                ];
            });
        }
    }

    /** The same question again, for whoever signs in next. Null when the app asked for one particular person. */
    private function switchAccountUrl(Request $request): ?string
    {
        // An app that sent id_token_hint would only get an error for anyone else.
        if ($request->query('id_token_hint') !== null) {
            return null;
        }
        // The new account is asked for its consent too, when the app wants it asked every time.
        $asksConsent = in_array('consent', explode(' ', (string) $request->query('prompt')), true);

        return route('passport.authorizations.authorize', [...$request->query(), 'prompt' => $asksConsent ? 'select_account consent' : 'select_account'], false);
    }
}
