<?php

namespace App\Providers;

use App\Actions\Auth\CheckSignInCredentials;
use App\Enums\LoginLockoutStage;
use App\Http\Responses\FailedTwoFactorResponse;
use App\Http\Responses\SignedInResponse;
use App\Http\Responses\SignedOutResponse;
use App\Http\Responses\VerifiedResponse;
use App\Services\Authentication\AuditLoginLockout;
use App\Services\Authentication\TwoFactorAuthenticationProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider as TwoFactorProviderContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\RedirectAsIntended;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TwoFactorProviderContract::class, TwoFactorAuthenticationProvider::class);
        $this->app->singleton(FailedTwoFactorLoginResponse::class, FailedTwoFactorResponse::class);
        $this->app->scoped(RedirectsIfTwoFactorAuthenticatable::class, CheckSignInCredentials::class);
        $this->app->singleton(LogoutResponse::class, SignedOutResponse::class);
        $this->app->singleton(VerifyEmailResponse::class, VerifiedResponse::class);
        $this->app->singleton(LoginResponse::class, SignedInResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, SignedInResponse::class);
        // Used after an email address is verified; it continues to the same intended page.
        $this->app->bind(RedirectAsIntended::class, SignedInResponse::class);
    }

    public function boot(): void
    {
        Fortify::loginView(function (): Response {
            // Also covers sessions that ended without pressing "Sign out": Back cannot show their pages.
            Inertia::clearHistory();

            return Inertia::render('auth/Login');
        });
        Fortify::twoFactorChallengeView(fn (): Response => Inertia::render('auth/TwoFactorChallenge'));
        RateLimiter::for('two-factor', fn (Request $request): array => [
            Limit::perMinute(5)->by('two-factor:user:'.(string) $request->session()->get('login.id', 'guest'))
                ->response(fn (Request $request, array $headers) => app(AuditLoginLockout::class)->respond($request, $headers, LoginLockoutStage::TwoFactor)),
            Limit::perMinute(30)->by('two-factor:ip:'.$request->ip())->response(app(AuditLoginLockout::class)->respond(...)),
        ]);
        RateLimiter::for('password-confirmation', fn (Request $request): Limit => Limit::perMinute(5)->by('password-confirmation:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('two-factor-settings', fn (Request $request): Limit => Limit::perMinute(5)->by('two-factor-settings:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('login', function (Request $request): array {
            $email = is_string($request->input('email')) ? strtolower($request->input('email')) : '';

            return [
                Limit::perMinute(5)->by('login:email:'.$email.':'.$request->ip())
                    ->response(fn (Request $request, array $headers) => app(AuditLoginLockout::class)->respond($request, $headers, LoginLockoutStage::Password)),
                Limit::perMinute(30)->by('login:ip:'.$request->ip())->response(app(AuditLoginLockout::class)->respond(...)),
            ];
        });
        RateLimiter::for('registration', fn (Request $request): Limit => Limit::perHour(10)->by('registration:'.$request->ip()));
        RateLimiter::for('forgot-password', function (Request $request): array {
            $email = is_string($request->input('email')) ? strtolower($request->input('email')) : '';

            return [
                Limit::perHour(3)->by('forgot-password:email:'.$email),
                Limit::perHour(10)->by('forgot-password:ip:'.$request->ip()),
            ];
        });
        RateLimiter::for('reset-password', fn (Request $request): Limit => Limit::perMinute(5)->by('reset-password:'.$request->ip()));
        RateLimiter::for('verification', fn (Request $request): Limit => Limit::perHour(6)->by('verification:'.$request->user()?->getAuthIdentifier()));
        // Apart from 'verification', so that wrong passwords and resends cannot block the link that opens the account.
        RateLimiter::for('verification-link', fn (Request $request): Limit => Limit::perHour(6)->by('verification-link:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('one-time-secrets', fn (Request $request): Limit => Limit::perMinute(30)->by('one-time-secrets:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('account-changes', fn (Request $request): Limit => Limit::perMinute(10)->by('account-changes:'.$request->user()?->getAuthIdentifier()));
    }
}
