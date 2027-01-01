<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Requests\OAuth\AuthorizeRequest;
use App\Models\Consent;
use App\Models\OAuthClient;
use App\Models\User;
use App\Services\OAuth\OidcAuthorizationRequest;
use App\Services\OAuth\ReadToken;
use App\Support\ReturnAddress;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Passport\Client;
use Laravel\Passport\Contracts\AuthorizationViewResponse;
use Laravel\Passport\Exceptions\OAuthServerException;
use Laravel\Passport\Http\Controllers\AuthorizationController as PassportAuthorizationController;
use Laravel\Passport\Scope;
use League\OAuth2\Server\Exception\OAuthServerException as LeagueException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

class AuthorizationController extends PassportAuthorizationController
{
    /** The way back from the sign-in page takes seconds. After that, somebody else may be at the computer. */
    private const SECONDS_TO_RETURN = 60;

    /** Whether this person signed in because this controller sent them to the sign-in page a moment ago. */
    private bool $justSignedIn = false;

    public function authorize(ServerRequestInterface $psrRequest, Request $request, ResponseInterface $psrResponse, AuthorizationViewResponse $viewResponse): Response|AuthorizationViewResponse
    {
        // A stale consent form must not survive a new authorization request.
        $request->session()->forget(['authToken', 'authRequest']);
        app(AuthorizeRequest::class);

        $authTime = $request->session()->get('oidc.auth_time');
        $this->justSignedIn = $request->session()->get('promptedForLogin', false)
            && ! $request->session()->get('oidc.remembered', false) && is_int($authTime) && now()->timestamp - $authTime <= self::SECONDS_TO_RETURN;
        if (! $this->justSignedIn) {
            // Left behind by someone who never finished signing in. Passport would skip the next prompt because of it.
            $request->session()->forget('promptedForLogin');
        }

        // Automatic saved-consent approval must serialize with disconnect, too.
        // ClientRepository::findActive acquires the issuance lock inside this transaction.
        return DB::transaction(fn () => parent::authorize($psrRequest, $request, $psrResponse, $viewResponse));
    }

    /** @return Scope[] */
    protected function parseScopes(AuthorizationRequestInterface $authRequest): array
    {
        /** @var User $user */
        $user = $this->guard->user();
        $silent = request()->query('prompt') === 'none';

        if ($this->mustSignInAgain($authRequest, $user)) {
            // Signing in once more would not help someone who has just done it.
            if ($silent || $this->justSignedIn) {
                throw OAuthServerException::loginRequired($authRequest);
            }
            $this->guard->logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
            $this->promptForLogin(request());
        }

        if ($silent && $user->nextSetupStep() !== null) {
            throw $this->interactionRequired($authRequest);
        }

        $allowed = Gate::forUser($user)->inspect('authorize', $this->clients->find($authRequest->getClient()->getIdentifier()));
        if ($allowed->denied() && $silent) {
            // The app asked without showing anything, so nobody would see Aether's own page.
            throw new OAuthServerException(LeagueException::accessDenied(
                redirectUri: ReturnAddress::with((string) $authRequest->getRedirectUri(), ['state' => $authRequest->getState()])));
        }
        $allowed->authorize();

        if ($authRequest instanceof OidcAuthorizationRequest) {
            $authRequest->authTime = request()->session()->get('oidc.auth_time');
        }

        return parent::parseScopes($authRequest);
    }

    /** The person has to finish something in Aether first, and a silent request cannot show them that. */
    private function interactionRequired(AuthorizationRequestInterface $authRequest): OAuthServerException
    {
        return new OAuthServerException(new LeagueException('The person has to finish something in their account first.', 9, 'interaction_required', 401, null,
            ReturnAddress::with((string) $authRequest->getRedirectUri(), ['state' => $authRequest->getState()])));
    }

    private function mustSignInAgain(AuthorizationRequestInterface $authRequest, User $user): bool
    {
        $session = request()->session();
        $authTime = $session->get('oidc.auth_time');
        $known = is_int($authTime) && $session->get('oidc.user_id') === (string) $user->id;
        $asksWhoItIs = collect($authRequest->getScopes())->contains(fn ($scope): bool => $scope->getIdentifier() === 'openid');
        // Aether may not guess when somebody signed in.
        if ($asksWhoItIs && ! $known) {
            return true;
        }

        $hint = request()->query('id_token_hint');
        if (is_string($hint) && app(ReadToken::class)->identity($hint)['user_id'] !== $user->public_id) {
            return true;
        }
        if ($this->justSignedIn) {
            return false;
        }

        $maximumAge = request()->query('max_age');
        // A remembered browser opened the session by itself, so nobody typed a password at that time.
        $tooLongAgo = is_string($maximumAge) && (! $known || $session->get('oidc.remembered', false)
            || now()->timestamp - $authTime > (int) $maximumAge);

        // One browser has one Aether account at a time, so choosing another one means signing in again.
        return $tooLongAgo || in_array('select_account', explode(' ', (string) request()->query('prompt')), true);
    }

    protected function canReuseConsent(ServerRequestInterface $psrRequest, AuthorizationRequestInterface $authRequest): bool
    {
        $client = OAuthClient::query()->find($authRequest->getClient()->getIdentifier());

        // Any local program could pretend to be the app they once allowed (RFC 8252).
        return $client !== null && ! $client->returnsToInstalledApp((string) $authRequest->getRedirectUri())
            && parent::canReuseConsent($psrRequest, $authRequest);
    }

    /** @param Scope[] $scopes */
    protected function hasGrantedScopes(Authenticatable $user, Client $client, array $scopes): bool
    {
        // Consent survives token expiry, but an explicit user revocation always wins.
        $consent = Consent::query()->where('user_id', $user->getAuthIdentifier())
            ->where('client_id', $client->getKey())->whereNull('revoked_at')->first();

        return $consent && ! array_diff(array_map(fn ($scope): string => $scope->id, $scopes), $consent->scopes);
    }
}
