<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ListApplications;
use App\Actions\Admin\RestoreApplication;
use App\Actions\Admin\SuspendApplication;
use App\Actions\Developer\DeleteApplication;
use App\Actions\Developer\UndeleteApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmApplicationActionRequest;
use App\Http\Requests\Admin\DeleteApplicationRequest;
use App\Http\Requests\Admin\ListApplicationsRequest;
use App\Http\Requests\Admin\RestoreApplicationRequest;
use App\Http\Requests\Admin\SuspendApplicationRequest;
use App\Http\Resources\AdminApplicationResource;
use App\Http\Resources\DeveloperApplicationResource;
use App\Models\OAuthClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ApplicationController extends Controller
{
    public function index(ListApplicationsRequest $request, ListApplications $action): Response
    {
        Gate::authorize('administerAny', OAuthClient::class);
        $filters = $request->safe()->only(['search', 'status', 'type', 'verification']);
        $applications = $action->handle($filters);
        $applications->through(fn (OAuthClient $client): array => [
            ...(new DeveloperApplicationResource($client))->resolve($request),
            'owner' => $client->owner?->name,
            'canRevokeTokens' => Gate::allows('revokeTokens', $client),
            'canDelete' => Gate::allows('deleteAsAdministrator', $client),
        ]);

        return Inertia::render('admin/apps/Index', compact('applications', 'filters'));
    }

    public function show(OAuthClient $application): Response
    {
        Gate::authorize('administer', $application);

        return Inertia::render('admin/apps/Show', [
            'application' => (new AdminApplicationResource($application))->resolve(),
            'ownerSuspended' => $application->ownerSuspended(),
            'canSuspend' => Gate::allows('suspend', $application),
            'canRevokeTokens' => Gate::allows('revokeTokens', $application),
            'canRestore' => Gate::allows('restore', $application),
            'canDelete' => Gate::allows('deleteAsAdministrator', $application),
            'canUndelete' => Gate::allows('undeleteAsAdministrator', $application),
            'restorableUntil' => $application->restorableUntil()?->toIso8601String(),
            'canApproveMachine' => Gate::allows('approveMachine', $application),
            'canVerify' => Gate::allows('verify', $application),
            'canRemoveVerification' => Gate::allows('removeVerification', $application),
            'publicDetailsHash' => $application->publicDetailsHash(),
            'canTurnOnApi' => Gate::allows('turnOnApi', $application),
            'canTurnOffApi' => Gate::allows('turnOffApi', $application),
            'canAddFirstParty' => Gate::allows('addFirstParty', $application),
            'canRemoveFirstParty' => Gate::allows('removeFirstParty', $application),
            // Deleted services stay in the list, but have nothing to lose.
            'servicesUsingApi' => OAuthClient::query()->whereKey($application->introspection_client_ids ?? [])->where('revoked', false)->count(),
        ]);
    }

    public function destroy(DeleteApplicationRequest $request, OAuthClient $application, DeleteApplication $action): RedirectResponse
    {
        $action->handle($application, 'deleteAsAdministrator');

        // Back to where it was asked: the page of the app, or the list with its page and filters.
        return redirect()->back(fallback: route('admin.apps.index'))->with('status', 'Application deleted. Its keys no longer work.');
    }

    public function undelete(ConfirmApplicationActionRequest $request, OAuthClient $application, UndeleteApplication $action): RedirectResponse
    {
        $action->handle($application, 'undeleteAsAdministrator');

        return to_route('admin.apps.show', $application)->with('status', 'Deletion undone. Old keys and tokens stay invalid.');
    }

    public function suspend(SuspendApplicationRequest $request, OAuthClient $application, SuspendApplication $action): RedirectResponse
    {
        $action->handle($application);

        return to_route('admin.apps.show', $application)->with('status', 'Application suspended. It no longer has access.');
    }

    public function restore(RestoreApplicationRequest $request, OAuthClient $application, RestoreApplication $action): RedirectResponse
    {
        $action->handle($application);

        return to_route('admin.apps.show', $application)->with('status', 'Application restored to Testing. Old tokens stay invalid.');
    }
}
