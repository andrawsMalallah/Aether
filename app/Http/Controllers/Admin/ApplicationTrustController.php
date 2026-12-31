<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ChangeFirstParty;
use App\Actions\Admin\ChangeMachineApi;
use App\Actions\Admin\ChangeVerification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmApplicationActionRequest;
use App\Http\Requests\Admin\VerifyApplicationRequest;
use App\Models\OAuthClient;
use Illuminate\Http\RedirectResponse;

/** What only an administrator can trust an app with. */
class ApplicationTrustController extends Controller
{
    public function verify(VerifyApplicationRequest $request, OAuthClient $application, ChangeVerification $action): RedirectResponse
    {
        $action->verify($application, $request->string('seen')->toString());

        return $this->back($application, 'App verified. People now see its name and logo.');
    }

    public function removeVerification(ConfirmApplicationActionRequest $request, OAuthClient $application, ChangeVerification $action): RedirectResponse
    {
        $action->remove($application);

        return $this->back($application, 'Verification removed. People now see the web address of this app.');
    }

    public function turnOnApi(ConfirmApplicationActionRequest $request, OAuthClient $application, ChangeMachineApi $action): RedirectResponse
    {
        $action->handle($application, true);

        return $this->back($application, 'This app is now an API. You can choose it when you approve a machine app.');
    }

    public function turnOffApi(ConfirmApplicationActionRequest $request, OAuthClient $application, ChangeMachineApi $action): RedirectResponse
    {
        $action->handle($application, false);

        return $this->back($application, 'This app is no longer an API. Machine apps can no longer call it.');
    }

    public function addFirstParty(ConfirmApplicationActionRequest $request, OAuthClient $application, ChangeFirstParty $action): RedirectResponse
    {
        $action->handle($application, true);

        return $this->back($application, 'This is now a first-party app. People sign in to it without being asked.');
    }

    public function removeFirstParty(ConfirmApplicationActionRequest $request, OAuthClient $application, ChangeFirstParty $action): RedirectResponse
    {
        $action->handle($application, false);

        return $this->back($application, 'This is no longer a first-party app. People are asked before they sign in to it.');
    }

    private function back(OAuthClient $application, string $status): RedirectResponse
    {
        return to_route('admin.apps.show', $application)->with('status', $status);
    }
}
