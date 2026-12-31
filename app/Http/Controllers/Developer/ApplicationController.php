<?php

namespace App\Http\Controllers\Developer;

use App\Actions\Developer\ListApplications;
use App\Actions\Developer\RegisterApplication;
use App\Actions\Developer\UpdateApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Developer\RegisterApplicationRequest;
use App\Http\Requests\Developer\UpdateApplicationRequest;
use App\Http\Resources\DeveloperApplicationDetailResource;
use App\Http\Resources\DeveloperApplicationResource;
use App\Models\OAuthClient;
use App\Models\User;
use App\Services\OAuth\OidcMetadata;
use App\Support\IntegrationExamples;
use App\Support\RecentPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ApplicationController extends Controller
{
    public function create(): InertiaResponse
    {
        Gate::authorize('create', OAuthClient::class);

        return Inertia::render('developer/Create', ['scopes' => $this->identityScopes(), 'machine' => false]);
    }

    public function store(RegisterApplicationRequest $request, RegisterApplication $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $client = $action->handle($user, $request->validated());
        // Only an encrypted, app-bound one-time handoff enters session storage.
        if ($client->confidential()) {
            $request->session()->put('developer.credentials.'.$client->id, Crypt::encryptString($client->plainSecret));
        }

        return to_route('developer.apps.show', $client)->with('status', 'Your app has been registered.')
            ->header('Cache-Control', 'no-store, private');
    }

    public function createMachine(): InertiaResponse
    {
        Gate::authorize('create', OAuthClient::class);

        return Inertia::render('developer/Create', ['scopes' => [], 'machine' => true]);
    }

    public function show(Request $request, OAuthClient $application, OidcMetadata $metadata): InertiaResponse
    {
        Gate::authorize('view', $application);
        $managed = $application->supportsDeveloperManagement();

        return Inertia::render('developer/Show', [
            'application' => (new DeveloperApplicationDetailResource($application))->resolve($request),
            'canRegenerate' => Gate::allows('regenerateSecret', $application),
            'canPublish' => Gate::allows('publish', $application),
            'integration' => $managed ? array_intersect_key($metadata->discovery(), array_flip([
                'issuer', 'token_endpoint', 'revocation_endpoint',
            ])) : null,
            'examples' => $managed ? IntegrationExamples::for($application->app_type) : [],
            // The page fetches the secret itself: a prop would be saved in the browser's history.
            'secretReady' => $application->confidential() && $request->session()->has('developer.credentials.'.$application->id),
        ]);
    }

    public function edit(Request $request, OAuthClient $application): InertiaResponse
    {
        Gate::authorize('update', $application);

        return Inertia::render('developer/Edit', [
            'application' => (new DeveloperApplicationDetailResource($application))->resolve($request),
            'scopes' => $this->identityScopes(),
            'passwordConfirmed' => RecentPassword::given($request),
        ]);
    }

    public function update(UpdateApplicationRequest $request, OAuthClient $application, UpdateApplication $action): RedirectResponse
    {
        $action->handle($application, $request->validated(), $request->passwordConfirmed());

        return to_route('developer.apps.show', $application)->with('status', 'Your app settings have been saved.');
    }

    public function index(Request $request, ListApplications $action): InertiaResponse
    {
        Gate::authorize('viewAny', OAuthClient::class);
        /** @var User $user */
        $user = $request->user();
        $applications = $action->handle($user);
        $applications->through(fn (OAuthClient $client): array => [
            ...(new DeveloperApplicationResource($client))->resolve($request),
            'canUpdate' => Gate::allows('update', $client),
            'canDelete' => Gate::allows('delete', $client),
        ]);

        return Inertia::render('developer/Index', ['applications' => $applications]);
    }

    /** @return array<string, string> the scopes an owner may choose, with their labels */
    private function identityScopes(): array
    {
        return array_intersect_key(config('oauth.scopes'), array_flip(['openid', 'profile', 'email']));
    }
}
