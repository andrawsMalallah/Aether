<?php

namespace App\Http\Requests\Developer;

use App\Enums\OAuthAppType;
use App\Models\OAuthClient;
use App\Support\RecentPassword;
use Illuminate\Support\Facades\Gate;

class UpdateApplicationRequest extends RegisterApplicationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        // Type and credential model are fixed at registration, never changed through settings.
        unset($rules['app_type']);
        $rules['logo'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'];
        // UpdateApplication needs it when a return address changes; it can tell, this form cannot.
        $rules['current_password'] = ['nullable', 'string', 'current_password:web'];

        return $rules;
    }

    /** The rules have already refused a wrong password. */
    public function passwordConfirmed(): bool
    {
        return RecentPassword::given($this) || $this->filled('current_password');
    }

    public function authorize(): bool
    {
        return Gate::allows('update', $this->route('application'));
    }

    protected function currentName(): ?string
    {
        $application = $this->route('application');

        return $application instanceof OAuthClient ? $application->name : null;
    }

    protected function isMachineApplication(): bool
    {
        $application = $this->route('application');

        return $application instanceof OAuthClient && $application->app_type === OAuthAppType::Machine;
    }

    protected function isMobileApplication(): bool
    {
        $application = $this->route('application');

        // Use the saved type so forged settings input cannot relax Mobile callback validation.
        return $application instanceof OAuthClient && $application->app_type === OAuthAppType::Mobile;
    }

    protected function getRedirectUrl(): string
    {
        /** @var OAuthClient $application */
        $application = $this->route('application');

        return route('developer.apps.edit', $application);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'logo.uploaded' => 'The logo could not be uploaded. Try again, or choose a smaller picture.',
            'logo.image' => 'Choose a JPG, PNG or WebP picture.',
            'logo.mimes' => 'Choose a JPG, PNG or WebP picture.',
            'logo.max' => 'The logo must be 2 MB or smaller.',
            'logo.dimensions' => 'The logo can be at most 4096 × 4096 pixels.',
        ];
    }
}
