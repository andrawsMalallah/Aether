<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListUsers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Resources\AdminUserResource;
use App\Http\Resources\DeveloperApplicationResource;
use App\Models\OAuthClient;
use App\Models\Setting;
use App\Models\User;
use App\Services\PrivateStorage;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    public function index(ListUsersRequest $request, ListUsers $action): Response
    {
        Gate::authorize('administerAny', User::class);
        $filters = $request->safe()->only(['search', 'role', 'verification']);
        $users = $action->handle($filters);
        $users->through(fn (User $user): array => [
            ...(new AdminUserResource($user))->resolve($request),
            'canSuspend' => Gate::allows('suspend', $user),
            'canRestore' => Gate::allows('restore', $user),
        ]);

        return Inertia::render('admin/users/Index', [...compact('users', 'filters'), 'registrationOpen' => Setting::registrationOpen()]);
    }

    public function show(ListUsersRequest $request, User $user): Response
    {
        Gate::authorize('administer', $user);
        Gate::authorize('administerAny', OAuthClient::class);
        $applications = OAuthClient::query()->select(['id', 'name', 'app_type', 'status', 'revoked'])
            ->where('owner_type', $user->getMorphClass())->where('owner_id', $user->getKey())
            ->orderBy('id')->paginate(12);
        $applications->through(fn (OAuthClient $client): array => (new DeveloperApplicationResource($client))->resolve($request));

        return Inertia::render('admin/users/Show', [
            'user' => (new AdminUserResource($user))->resolve($request),
            'twoFactorEnabled' => $user->hasEnabledTwoFactorAuthentication(),
            'can' => [
                'suspend' => Gate::allows('suspend', $user),
                'restore' => Gate::allows('restore', $user),
                'signOut' => Gate::allows('signOut', $user),
                'requirePasswordReset' => Gate::allows('requirePasswordReset', $user),
                'addAdministrator' => Gate::allows('addAdministrator', $user),
                'removeAdministrator' => Gate::allows('removeAdministrator', $user),
            ],
            'applications' => $applications,
        ]);
    }

    public function avatar(User $user): StreamedResponse
    {
        Gate::authorize('administer', $user);
        abort_unless($user->avatar_path !== null && PrivateStorage::disk()->exists($user->avatar_path), 404);

        return PrivateStorage::response($user->avatar_path, PrivateStorage::disk()->mimeType($user->avatar_path) ?: 'application/octet-stream', ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
