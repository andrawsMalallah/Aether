<?php

use App\Http\Controllers\Account\AccountDeletionController;
use App\Http\Controllers\Account\AccountExportController;
use App\Http\Controllers\Account\ConnectedAppController;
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
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Developer\ApplicationController;
use App\Http\Controllers\Developer\ApplicationCredentialsController;
use App\Http\Controllers\Developer\ApplicationDeletionController;
use App\Http\Controllers\Developer\ApplicationPublicationController;
use App\Http\Controllers\Developer\DeveloperController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\Setup\AccountSetupController;
use App\Http\Controllers\Setup\TwoFactorSetupController;
use App\Http\Middleware\RequireAdministrator;
use App\Http\Middleware\RequireTwoFactorProof;
use App\Http\Middleware\RequireValidTwoFactorChallenge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;

// Reject malformed identifiers before PostgreSQL UUID route-model lookups.
Route::pattern('application', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');

Route::middleware(['auth', 'verified', RequireAdministrator::class])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/audit', [AuditLogController::class, 'index'])->name('audit.index');

    Route::prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        // Asked for the password before the form, so that a filled-in form is not lost.
        Route::get('/create', [AdminUserController::class, 'create'])->middleware('password.confirm')->name('create');
        Route::post('/', [AdminUserController::class, 'store'])->middleware(['password.confirm', 'throttle:account-changes'])->name('store');
        Route::get('/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('show');
        Route::get('/{user}/avatar', [AdminUserController::class, 'avatar'])->whereNumber('user')->name('avatar');
        Route::middleware(['password.confirm', 'throttle:account-changes'])->whereNumber('user')->group(function (): void {
            Route::post('/{user}/suspend', [UserAccessController::class, 'suspend'])->name('suspend');
            Route::post('/{user}/restore', [UserAccessController::class, 'restore'])->name('restore');
            Route::post('/{user}/sign-out', [UserAccessController::class, 'signOut'])->name('sign-out');
            Route::post('/{user}/require-password-reset', [UserAccessController::class, 'requirePasswordReset'])->name('require-password-reset');
            Route::delete('/{user}', [AdminUserController::class, 'destroy'])->name('destroy');
        });
    });

    Route::middleware(['password.confirm', 'throttle:account-changes'])
        ->prefix('registration')->name('registration.')->group(function (): void {
            Route::post('/close', [RegistrationSwitchController::class, 'close'])->name('close');
            Route::post('/open', [RegistrationSwitchController::class, 'open'])->name('open');
        });

    Route::prefix('apps')->name('apps.')->group(function (): void {
        Route::get('/', [AdminApplicationController::class, 'index'])->name('index');
        Route::get('/{application}', [AdminApplicationController::class, 'show'])->name('show');
        Route::get('/{application}/approve-machine', [MachineApprovalController::class, 'show'])
            ->middleware('password.confirm')->name('machine.approve.confirm');
        Route::middleware(['password.confirm', 'throttle:account-changes'])->group(function (): void {
            Route::post('/{application}/approve-machine', [MachineApprovalController::class, 'store'])->name('machine.approve');
            Route::post('/{application}/revoke-tokens', [ApplicationTokenRevocationController::class, 'store'])->name('tokens.revoke');
            Route::post('/{application}/verify', [ApplicationTrustController::class, 'verify'])->name('verify');
            Route::post('/{application}/remove-verification', [ApplicationTrustController::class, 'removeVerification'])->name('verification.remove');
            Route::post('/{application}/turn-on-api', [ApplicationTrustController::class, 'turnOnApi'])->name('api.turn-on');
            Route::post('/{application}/turn-off-api', [ApplicationTrustController::class, 'turnOffApi'])->name('api.turn-off');
            Route::post('/{application}/add-first-party', [ApplicationTrustController::class, 'addFirstParty'])->name('first-party.add');
            Route::post('/{application}/remove-first-party', [ApplicationTrustController::class, 'removeFirstParty'])->name('first-party.remove');
            Route::delete('/{application}', [AdminApplicationController::class, 'destroy'])->name('destroy');
            Route::post('/{application}/undelete', [AdminApplicationController::class, 'undelete'])->name('undelete');
            Route::post('/{application}/suspend', [AdminApplicationController::class, 'suspend'])->name('suspend');
            Route::post('/{application}/restore', [AdminApplicationController::class, 'restore'])->name('restore');
        });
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
    Route::get('/email/verify', [EmailVerificationController::class, 'show'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)->middleware(['signed', 'throttle:verification-link'])->name('verification.verify');
    Route::middleware('throttle:verification')->group(function (): void {
        Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])->name('verification.send');
        Route::put('/email/verify/address', [EmailVerificationController::class, 'update'])->name('verification.address.update');
    });
    Route::delete('/email/verify/address', [EmailVerificationController::class, 'cancel'])->middleware('throttle:account-changes')->name('verification.address.cancel');
    // Not behind "verified": the new address may be the first one of this account that works.
    Route::get('/settings/email/verify/{user}/{hash}', [ProfileController::class, 'verifyEmail'])->middleware(['signed', 'throttle:account-changes'])->name('account.email.verify');
});

// What an account has to finish first, see RequireFinishedSetup.
Route::middleware('auth')->prefix('setup')->name('setup.')->group(function (): void {
    Route::get('/account', [AccountSetupController::class, 'show'])->name('account');
    Route::post('/account', [AccountSetupController::class, 'store'])->middleware('throttle:account-changes')->name('account.store');
    Route::get('/two-factor', [TwoFactorSetupController::class, 'show'])->middleware(['verified', 'password.confirm'])->name('two-factor');
});

// Addresses follow the sidebar; the account. route names stay because account checks match on them.
Route::middleware(['auth', 'verified'])->name('account.')->group(function (): void {
    Route::get('/overview', OverviewController::class)->name('overview');
    Route::get('/developer', [DeveloperController::class, 'show'])->name('developer');
    Route::post('/developer/enable', [DeveloperController::class, 'enable'])->middleware('throttle:account-changes')->name('developer.enable');

    Route::prefix('security')->group(function (): void {
        Route::get('/delete-account/pending', [AccountDeletionController::class, 'pending'])->name('deletion.pending');
        Route::post('/delete-account/cancel', [AccountDeletionController::class, 'cancel'])->middleware('throttle:account-changes')->block(10, 5)->name('deletion.cancel');
        // Open without a password: only their actions, in the group below, ask for one.
        Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::get('/connected-apps', [ConnectedAppController::class, 'index'])->name('connected-apps.index');
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/delete-account', [AccountDeletionController::class, 'show'])->name('deletion.show');
            Route::post('/delete-account', [AccountDeletionController::class, 'store'])->middleware('throttle:account-changes')->block(10, 5)->name('deletion.store');
            Route::get('/data', [AccountExportController::class, 'index'])->name('export.index');
            Route::post('/data', [AccountExportController::class, 'store'])->middleware('throttle:account-changes')->name('export.store');
            Route::get('/data/{accountExport}/download', [AccountExportController::class, 'download'])->whereUuid('accountExport')->name('export.download');
            Route::get('/2fa', [TwoFactorController::class, 'show'])->name('security');
            Route::post('/connected-apps/{consent}/disconnect', [ConnectedAppController::class, 'disconnect'])
                ->whereNumber('consent')->middleware('throttle:account-changes')->name('connected-apps.disconnect');
            Route::post('/sessions/revoke', [SessionController::class, 'revoke'])->middleware('throttle:account-changes')->name('sessions.revoke');
            Route::post('/sessions/revoke-others', [SessionController::class, 'revokeOthers'])->middleware('throttle:account-changes')->name('sessions.revoke-others');
            Route::post('/2fa', [TwoFactorController::class, 'enable'])->middleware('throttle:account-changes')->name('two-factor.enable');
            Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:two-factor-settings')->name('two-factor.confirm');
            Route::post('/2fa/recovery-codes', [TwoFactorController::class, 'regenerate'])->middleware([RequireTwoFactorProof::class, 'throttle:account-changes'])->name('two-factor.regenerate');
            Route::post('/2fa/reveal', [TwoFactorController::class, 'reveal'])->middleware([RequireTwoFactorProof::class, 'throttle:one-time-secrets'])->block(10, 5)->name('two-factor.reveal');
            Route::delete('/2fa', [TwoFactorController::class, 'disable'])->middleware('throttle:account-changes')->name('two-factor.disable');
            // Only for administrators, who cannot turn it off.
            Route::middleware(RequireTwoFactorProof::class)->group(function (): void {
                Route::post('/2fa/replace', [TwoFactorController::class, 'startReplacement'])->middleware('throttle:account-changes')->name('two-factor.replace');
                Route::post('/2fa/replace/confirm', [TwoFactorController::class, 'confirmReplacement'])->middleware('throttle:two-factor-settings')->name('two-factor.replace.confirm');
                Route::delete('/2fa/replace', [TwoFactorController::class, 'cancelReplacement'])->middleware('throttle:account-changes')->name('two-factor.replace.cancel');
            });
        });
    });

    Route::prefix('settings')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        // The theme is kept in the browser, so the server only shows the page.
        Route::inertia('/preferences', 'settings/Preferences')->name('preferences');
        Route::get('/avatar', [ProfileController::class, 'avatar'])->name('avatar');
        Route::delete('/avatar', [ProfileController::class, 'removeAvatar'])->middleware('throttle:account-changes')->name('avatar.remove');
        Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:account-changes')->name('profile.update');
        Route::put('/password', [ProfileController::class, 'password'])->middleware('throttle:account-changes')->name('password.update');
        Route::put('/email', [ProfileController::class, 'email'])->middleware('throttle:account-changes')->name('email.update');
    });
});

Route::middleware(['auth', 'verified'])->prefix('developer/apps')->name('developer.apps.')->group(function (): void {
    Route::get('/', [ApplicationController::class, 'index'])->name('index');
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
