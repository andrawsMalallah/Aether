<?php

namespace App\Http\Requests\Developer;

use App\Enums\OAuthAppType;
use App\Models\OAuthClient;
use App\Rules\UnreservedApplicationName;
use App\Rules\WebApplicationUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RegisterApplicationRequest extends FormRequest
{
    // App names appear in emails and on the consent screen, so they must stay plain text on one line.
    private const ONE_LINE_NAME = 'not_regex:/[\p{Cc}\p{Zl}\p{Zp}]/u';

    protected $redirectRoute = 'developer.apps.create';

    public function authorize(): bool
    {
        return Gate::allows('create', OAuthClient::class);
    }

    protected function prepareForValidation(): void
    {
        // Derive the stored lists from the visible form fields, never a caller-supplied array.
        $this->merge([
            'redirect_uris' => $this->addressesIn('redirect_urls'),
            'post_logout_redirect_uris' => $this->addressesIn('logout_urls'),
        ]);
    }

    /** @return list<string> the addresses of a field, which holds one per line */
    private function addressesIn(string $field): array
    {
        $addresses = $this->input($field);

        return is_string($addresses) && strlen($addresses) <= 22000
            ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $addresses) ?: []), fn (string $address): bool => $address !== ''))
            : [];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->isMachineApplication()) {
            return [
                'app_type' => ['required', 'string', Rule::in([OAuthAppType::Machine->value])],
                'name' => ['required', 'string', 'max:255', self::ONE_LINE_NAME, new UnreservedApplicationName($this->currentName())],
                'homepage_url' => ['nullable', 'string', 'max:255', new WebApplicationUrl],
                'privacy_url' => ['prohibited'],
                'redirect_urls' => ['prohibited'],
                'logout_urls' => ['prohibited'],
                'scopes' => ['prohibited'],
            ];
        }

        // An installed app waits for the answer on the person's own computer.
        $address = ['required', 'string', 'max:2048', 'distinct:strict', new WebApplicationUrl($this->isMobileApplication() ? WebApplicationUrl::LOCAL_ADDRESSES : WebApplicationUrl::LOCAL_HOSTS)];

        return [
            'app_type' => ['required', 'string', Rule::in([OAuthAppType::Web->value, OAuthAppType::Spa->value, OAuthAppType::Mobile->value])],
            'name' => ['required', 'string', 'max:255', self::ONE_LINE_NAME, new UnreservedApplicationName($this->currentName())],
            'homepage_url' => ['nullable', 'string', 'max:255', new WebApplicationUrl],
            'privacy_url' => ['nullable', 'string', 'max:255', new WebApplicationUrl],
            'redirect_urls' => ['required', 'string', 'max:22000'],
            'redirect_uris' => ['required', 'array', 'min:1', 'max:10'],
            'redirect_uris.*' => $address,
            'logout_urls' => ['nullable', 'string', 'max:22000'],
            'post_logout_redirect_uris' => ['array', 'max:10'],
            'post_logout_redirect_uris.*' => $address,
            'scopes' => ['required', 'array', 'min:1', 'max:3', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_array($value) && ! in_array('openid', $value, true)) {
                    $fail('Tick “Sign you in”. Aether sign-in needs it.');
                }
            }],
            'scopes.*' => ['required', 'string', 'distinct:strict', Rule::in(['openid', 'profile', 'email'])],
        ];
    }

    /** The saved name while editing an app; a new app has none. */
    protected function currentName(): ?string
    {
        return null;
    }

    protected function isMachineApplication(): bool
    {
        return $this->input('app_type') === OAuthAppType::Machine->value;
    }

    protected function isMobileApplication(): bool
    {
        return $this->input('app_type') === OAuthAppType::Mobile->value;
    }

    protected function getRedirectUrl(): string
    {
        return route($this->isMachineApplication() ? 'developer.apps.machine.create' : 'developer.apps.create');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'app name', 'homepage_url' => 'homepage address', 'privacy_url' => 'privacy policy address',
            'redirect_urls' => 'return addresses', 'redirect_uris' => 'return addresses',
            'redirect_uris.*' => 'return address', 'logout_urls' => 'sign-out addresses',
            'post_logout_redirect_uris' => 'sign-out addresses', 'post_logout_redirect_uris.*' => 'sign-out address',
            'scopes' => 'permissions', 'scopes.*' => 'permission',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'app_type.required' => 'Choose what kind of app it is.',
            'app_type.in' => 'Choose what kind of app it is.',
            'name.not_regex' => 'Use one line for the app name, without tabs or other control characters.',
            'redirect_urls.required' => 'Add at least one return address.',
            'redirect_uris.required' => 'Add at least one return address.',
            'redirect_urls.max' => 'The return addresses are too long.',
            'redirect_uris.max' => 'You can add up to 10 return addresses.',
            'redirect_uris.*.max' => 'This address is too long. Use at most 2048 characters.',
            'redirect_uris.*.distinct' => 'This address is listed twice.',
            'logout_urls.max' => 'The sign-out addresses are too long.',
            'post_logout_redirect_uris.max' => 'You can add up to 10 sign-out addresses.',
            'post_logout_redirect_uris.*.max' => 'This address is too long. Use at most 2048 characters.',
            'post_logout_redirect_uris.*.distinct' => 'This address is listed twice.',
            'scopes.required' => 'Tick at least “Sign you in”.',
        ];
    }
}
