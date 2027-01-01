<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateAccount;
use App\Actions\Admin\DeleteUnverifiedAccount;
use App\Actions\Admin\ListUsers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmUserActionRequest;
use App\Http\Requests\Admin\CreateAccountRequest;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Resources\AdminUserResource;
use App\Http\Resources\DeveloperApplicationResource;
use App\Models\OAuthClient;
use App\Models\Setting;
use App\Models\User;
use App\Services\PrivateStorage;
use Illuminate\Http\RedirectResponse;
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
                'delete' => Gate::allows('deleteUnverified', $user),
            ],
            'applications' => $applications,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('administerAny', User::class);

        return Inertia::render('admin/users/Create');
    }

    public function store(CreateAccountRequest $request, CreateAccount $action): RedirectResponse
    {
        $user = $action->handle($request->validated('name'), $request->validated('email'), $request->validated('password'), $request->validated('type') === 'admin');

        return to_route('admin.users.show', $user)->with('status', 'Account created. Aether did not email this person: give them the temporary password yourself.');
    }

    public function destroy(ConfirmUserActionRequest $request, User $user, DeleteUnverifiedAccount $action): RedirectResponse
    {
        $action->handle($user);

        return to_route('admin.users.index')->with('status', 'Account deleted. Its email address is free again.');
    }

    public function avatar(User $user): StreamedResponse
    {
        Gate::authorize('administer', $user);
        abort_unless($user->avatar_path !== null && PrivateStorage::disk()->exists($user->avatar_path), 404);

        return PrivateStorage::response($user->avatar_path, PrivateStorage::disk()->mimeType($user->avatar_path) ?: 'application/octet-stream', ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
