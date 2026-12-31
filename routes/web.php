<?php

use App\Http\Controllers\Account\AccountDeletionController;
use App\Http\Controllers\Account\AccountExportController;
use App\Http\Controllers\Account\ConnectedAppsController;
use App\Http\Controllers\Account\OverviewController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SessionController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\ApplicationTokenRevocationController;
use App\Http\Controllers\Admin\ApplicationTrustController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\MachineApprovalController;
use App\Http\Controllers\Admin\RegistrationSwitchController;
use App\Http\Controllers\Admin\UserAccessController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ConfirmTwoFactorController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Developer\ApplicationController;
use App\Http\Controllers\Developer\ApplicationCredentialsController;
use App\Http\Controllers\Developer\ApplicationDeletionController;
use App\Http\Controllers\Developer\ApplicationPublicationController;
use App\Http\Controllers\Developer\DeveloperController;
use App\Http\Controllers\PublicPageController;
use App\Http\Middleware\RequireAdministrator;
use App\Http\Middleware\RequireValidTwoFactorChallenge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController;
use Laravel\Fortify\Http\Controllers\EmailVerificationPromptController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;

// Reject malformed identifiers before PostgreSQL UUID route-model lookups.
Route::pattern('application', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');

Route::middleware(['auth', 'verified', RequireAdministrator::class])
    ->prefix('admin/users')->name('admin.users.')->group(function (): void {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::get('/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('show');
        Route::get('/{user}/avatar', [AdminUserController::class, 'avatar'])->whereNumber('user')->name('avatar');
        Route::middleware(['password.confirm', 'throttle:account-changes'])->whereNumber('user')->group(function (): void {
            Route::post('/{user}/suspend', [UserAccessController::class, 'suspend'])->name('suspend');
            Route::post('/{user}/restore', [UserAccessController::class, 'restore'])->name('restore');
            Route::post('/{user}/sign-out', [UserAccessController::class, 'signOut'])->name('sign-out');
            Route::post('/{user}/require-password-reset', [UserAccessController::class, 'requirePasswordReset'])->name('require-password-reset');
            Route::post('/{user}/add-administrator', [UserAccessController::class, 'addAdministrator'])->name('add-administrator');
            Route::post('/{user}/remove-administrator', [UserAccessController::class, 'removeAdministrator'])->name('remove-administrator');
        });
    });

Route::middleware(['auth', 'verified', RequireAdministrator::class, 'password.confirm', 'throttle:account-changes'])
    ->prefix('admin/registration')->name('admin.registration.')->group(function (): void {
        Route::post('/close', [RegistrationSwitchController::class, 'close'])->name('close');
        Route::post('/open', [RegistrationSwitchController::class, 'open'])->name('open');
    });

Route::middleware(['auth', 'verified', RequireAdministrator::class])
    ->get('/admin/audit', [AuditLogController::class, 'index'])->name('admin.audit.index');

Route::middleware(['auth', 'verified', RequireAdministrator::class])
    ->prefix('admin/apps')->name('admin.apps.')->group(function (): void {
        Route::get('/', [AdminApplicationController::class, 'index'])->name('index');
        Route::get('/{application}', [AdminApplicationController::class, 'show'])->name('show');
        Route::middleware('password.confirm')->group(function (): void {
            Route::post('/{application}/revoke-tokens', [ApplicationTokenRevocationController::class, 'store'])
                ->middleware('throttle:account-changes')->name('tokens.revoke');
            Route::get('/{application}/approve-machine', [MachineApprovalController::class, 'show'])->name('machine.approve.confirm');
            Route::post('/{application}/approve-machine', [MachineApprovalController::class, 'store'])
                ->middleware('throttle:account-changes')->name('machine.approve');
            Route::middleware('throttle:account-changes')->group(function (): void {
                Route::post('/{application}/verify', [ApplicationTrustController::class, 'verify'])->name('verify');
                Route::post('/{application}/remove-verification', [ApplicationTrustController::class, 'removeVerification'])->name('verification.remove');
                Route::post('/{application}/turn-on-api', [ApplicationTrustController::class, 'turnOnApi'])->name('api.turn-on');
                Route::post('/{application}/turn-off-api', [ApplicationTrustController::class, 'turnOffApi'])->name('api.turn-off');
                Route::post('/{application}/add-first-party', [ApplicationTrustController::class, 'addFirstParty'])->name('first-party.add');
                Route::post('/{application}/remove-first-party', [ApplicationTrustController::class, 'removeFirstParty'])->name('first-party.remove');
            });
            Route::delete('/{application}', [AdminApplicationController::class, 'destroy'])
                ->middleware('throttle:account-changes')->name('destroy');
            Route::post('/{application}/undelete', [AdminApplicationController::class, 'undelete'])
                ->middleware('throttle:account-changes')->name('undelete');
            Route::post('/{application}/suspend', [AdminApplicationController::class, 'suspend'])
                ->middleware('throttle:account-changes')->name('suspend');
            Route::post('/{application}/restore', [AdminApplicationController::class, 'restore'])
                ->middleware('throttle:account-changes')->name('restore');
        });
    });

Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/terms', [PublicPageController::class, 'terms'])->name('terms');
Route::get('/privacy', [PublicPageController::class, 'privacy'])->name('privacy');
Route::get('/report', [PublicPageController::class, 'report'])->name('report');

Route::middleware('guest')->group(function (): void {
    Route::get('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])->middleware(RequireValidTwoFactorChallenge::class)->name('two-factor.login');
    Route::post('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])->middleware([RequireValidTwoFactorChallenge::class, 'throttle:two-factor'])->name('two-factor.login.store');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:registration')->name('register.store');
    Route::inertia('/forgot-password', 'auth/ForgotPassword')->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'request'])->middleware('throttle:forgot-password')->name('password.email');
    Route::get('/reset-password/{token}', function (Request $request, string $token): Response {
        return Inertia::render('auth/ResetPassword', ['token' => $token, 'email' => is_string($request->query('email')) ? $request->query('email') : '']);
    })->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:reset-password')->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/email/verify', EmailVerificationPromptController::class)->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)->middleware(['signed', 'throttle:verification'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])->middleware('throttle:verification')->name('verification.send');
});

// The addresses follow the sidebar. The route names keep their account. prefix, which the account checks match on.
Route::middleware(['auth', 'verified'])->name('account.')->group(function (): void {
    Route::get('/overview', OverviewController::class)->name('overview');
    Route::get('/developer', [DeveloperController::class, 'show'])->name('developer');
    Route::post('/developer/enable', [DeveloperController::class, 'enable'])->middleware('throttle:account-changes')->name('developer.enable');

    Route::prefix('security')->group(function (): void {
        Route::get('/delete-account/pending', [AccountDeletionController::class, 'pending'])->name('deletion.pending');
        Route::post('/delete-account/cancel', [AccountDeletionController::class, 'cancel'])->middleware('throttle:account-changes')->block(10, 5)->name('deletion.cancel');
        // Open without a password: only their actions, in the group below, ask for one.
        Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::get('/connected-apps', [ConnectedAppsController::class, 'index'])->name('connected-apps.index');
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/delete-account', [AccountDeletionController::class, 'show'])->name('deletion.show');
            Route::post('/delete-account', [AccountDeletionController::class, 'store'])->middleware('throttle:account-changes')->block(10, 5)->name('deletion.store');
            Route::get('/data', [AccountExportController::class, 'index'])->name('export.index');
            Route::post('/data', [AccountExportController::class, 'store'])->middleware('throttle:account-changes')->name('export.store');
            Route::get('/data/{accountExport}/download', [AccountExportController::class, 'download'])->whereUuid('accountExport')->name('export.download');
            Route::get('/2fa', [TwoFactorController::class, 'show'])->name('security');
            Route::post('/connected-apps/{consent}/disconnect', [ConnectedAppsController::class, 'disconnect'])
                ->whereNumber('consent')->middleware('throttle:account-changes')->name('connected-apps.disconnect');
            Route::post('/sessions/revoke', [SessionController::class, 'revoke'])->middleware('throttle:account-changes')->name('sessions.revoke');
            Route::post('/sessions/revoke-others', [SessionController::class, 'revokeOthers'])->middleware('throttle:account-changes')->name('sessions.revoke-others');
            Route::post('/2fa', [TwoFactorController::class, 'enable'])->middleware('throttle:account-changes')->name('two-factor.enable');
            Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:two-factor-settings')->name('two-factor.confirm');
            Route::post('/2fa/recovery-codes', [TwoFactorController::class, 'regenerate'])->middleware('throttle:account-changes')->name('two-factor.regenerate');
            Route::post('/2fa/reveal', [TwoFactorController::class, 'reveal'])->middleware('throttle:one-time-secrets')->block(10, 5)->name('two-factor.reveal');
            Route::delete('/2fa', [TwoFactorController::class, 'disable'])->middleware('throttle:account-changes')->name('two-factor.disable');
        });
    });

    Route::prefix('settings')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        // The theme is kept in the browser, so the server only shows the page.
        Route::inertia('/preferences', 'settings/Preferences')->name('preferences');
        Route::get('/avatar', [ProfileController::class, 'avatar'])->name('avatar');
        Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:account-changes')->name('profile.update');
        Route::put('/password', [ProfileController::class, 'password'])->middleware('throttle:account-changes')->name('password.update');
        Route::put('/email', [ProfileController::class, 'email'])->middleware('throttle:account-changes')->name('email.update');
        Route::get('/email/verify/{user}/{hash}', [ProfileController::class, 'verifyEmail'])->middleware(['signed', 'throttle:account-changes'])->name('email.verify');
    });
});

Route::middleware(['auth', 'verified'])->get('/developer/apps', [ApplicationController::class, 'index'])->name('developer.apps.index');
Route::middleware(['auth', 'verified'])->prefix('developer/apps')->name('developer.apps.')->group(function (): void {
    Route::get('/create', [ApplicationController::class, 'create'])->name('create');
    Route::get('/create-machine', [ApplicationController::class, 'createMachine'])->name('machine.create');
    Route::post('/', [ApplicationController::class, 'store'])->middleware('throttle:account-changes')->name('store');
    Route::get('/{application}/edit', [ApplicationController::class, 'edit'])->name('edit');
    Route::put('/{application}', [ApplicationController::class, 'update'])->middleware('throttle:account-changes')->name('update');
    Route::middleware('password.confirm')->group(function (): void {
        Route::post('/{application}/delete', [ApplicationDeletionController::class, 'store'])->middleware('throttle:account-changes')->block(10, 5)->name('delete.store');
        Route::post('/{application}/undelete', [ApplicationDeletionController::class, 'undo'])->middleware('throttle:account-changes')->block(10, 5)->name('undelete');
        Route::post('/{application}/secret', [ApplicationCredentialsController::class, 'store'])->middleware('throttle:account-changes')->block(10, 5)->name('secret.store');
        Route::post('/{application}/publish', [ApplicationPublicationController::class, 'store'])->middleware('throttle:account-changes')->name('publish.store');
    });
    Route::get('/{application}', [ApplicationController::class, 'show'])->name('show');
    Route::post('/{application}/secret/reveal', [ApplicationCredentialsController::class, 'reveal'])->middleware('throttle:one-time-secrets')->block(10, 5)->name('secret.reveal');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:password-confirmation')->name('password.confirm.store');
    // The account.two-factor. prefix makes SerializeAccountIdentityChanges lock the account meanwhile.
    Route::get('/confirm-two-factor', [ConfirmTwoFactorController::class, 'show'])->name('account.two-factor.check');
    Route::post('/confirm-two-factor', [ConfirmTwoFactorController::class, 'store'])->middleware('throttle:two-factor-settings')->name('account.two-factor.check.store');
});
