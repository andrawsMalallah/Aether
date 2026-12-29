<?php

use App\Http\Controllers\Account\AccountDeletionController;
use App\Http\Controllers\Account\AccountExportController;
use App\Http\Controllers\Account\ConnectedAppsController;
use App\Http\Controllers\Account\DeveloperController;
use App\Http\Controllers\Account\OverviewController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\SessionController;
use App\Http\Controllers\Admin\ApplicationController as AdminApplicationController;
use App\Http\Controllers\Admin\ApplicationTokenRevocationController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\MachineApprovalController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Developer\ApplicationController;
use App\Http\Controllers\Developer\ApplicationCredentialsController;
use App\Http\Controllers\Developer\ApplicationDeletionController;
use App\Http\Controllers\Developer\ApplicationPublicationController;
use App\Http\Controllers\PublicPageController;
use App\Http\Middleware\RequireAdministrator;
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
            Route::post('/{application}/suspend', [AdminApplicationController::class, 'suspend'])
                ->middleware('throttle:account-changes')->name('suspend');
            Route::post('/{application}/restore', [AdminApplicationController::class, 'restore'])
                ->middleware('throttle:account-changes')->name('restore');
        });
    });

Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/terms', [PublicPageController::class, 'terms'])->name('terms');
Route::get('/privacy', [PublicPageController::class, 'privacy'])->name('privacy');

Route::middleware('guest')->group(function (): void {
    Route::get('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])->name('two-factor.login');
    Route::post('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.login.store');
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::inertia('/register', 'auth/Register')->name('register');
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

Route::middleware(['auth', 'verified'])->prefix('account')->name('account.')->group(function (): void {
    Route::get('/', OverviewController::class)->name('overview');
    Route::get('/deletion/pending', [AccountDeletionController::class, 'pending'])->name('deletion.pending');
    Route::post('/deletion/cancel', [AccountDeletionController::class, 'cancel'])->middleware('throttle:account-changes')->block(10, 5)->name('deletion.cancel');
    Route::get('/developer', [DeveloperController::class, 'show'])->name('developer');
    Route::post('/developer/enable', [DeveloperController::class, 'enable'])->middleware('throttle:account-changes')->name('developer.enable');
    // Open without a password: only their actions, in the group below, ask for one.
    Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::get('/connected-apps', [ConnectedAppsController::class, 'index'])->name('connected-apps.index');
    Route::middleware('password.confirm')->group(function (): void {
        Route::get('/deletion', [AccountDeletionController::class, 'show'])->name('deletion.show');
        Route::post('/deletion', [AccountDeletionController::class, 'store'])->middleware('throttle:account-changes')->block(10, 5)->name('deletion.store');
        Route::get('/export', [AccountExportController::class, 'index'])->name('export.index');
        Route::post('/export', [AccountExportController::class, 'store'])->middleware('throttle:account-changes')->name('export.store');
        Route::get('/export/{accountExport}/download', [AccountExportController::class, 'download'])->whereUuid('accountExport')->name('export.download');
        Route::get('/security', [SecurityController::class, 'show'])->name('security');
        Route::post('/connected-apps/{consent}/disconnect', [ConnectedAppsController::class, 'disconnect'])
            ->whereNumber('consent')->middleware('throttle:account-changes')->name('connected-apps.disconnect');
        Route::post('/sessions/revoke', [SessionController::class, 'revoke'])->middleware('throttle:account-changes')->name('sessions.revoke');
        Route::post('/sessions/revoke-others', [SessionController::class, 'revokeOthers'])->middleware('throttle:account-changes')->name('sessions.revoke-others');
        Route::post('/two-factor', [SecurityController::class, 'enable'])->middleware('throttle:account-changes')->name('two-factor.enable');
        Route::post('/two-factor/confirm', [SecurityController::class, 'confirm'])->middleware('throttle:two-factor-settings')->name('two-factor.confirm');
        Route::post('/two-factor/recovery-codes', [SecurityController::class, 'regenerate'])->middleware('throttle:account-changes')->name('two-factor.regenerate');
        Route::post('/two-factor/reveal', [SecurityController::class, 'reveal'])->middleware('throttle:one-time-secrets')->block(10, 5)->name('two-factor.reveal');
        Route::delete('/two-factor', [SecurityController::class, 'disable'])->middleware('throttle:account-changes')->name('two-factor.disable');
    });
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::get('/avatar', [ProfileController::class, 'avatar'])->name('avatar');
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:account-changes')->name('profile.update');
    Route::put('/password', [ProfileController::class, 'password'])->middleware('throttle:account-changes')->name('password.update');
    Route::put('/email', [ProfileController::class, 'email'])->middleware('throttle:account-changes')->name('email.update');
    Route::get('/email/verify/{user}/{hash}', [ProfileController::class, 'verifyEmail'])->middleware(['signed', 'throttle:account-changes'])->name('email.verify');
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
        Route::post('/{application}/secret', [ApplicationCredentialsController::class, 'store'])->middleware('throttle:account-changes')->block(10, 5)->name('secret.store');
        Route::post('/{application}/publish', [ApplicationPublicationController::class, 'store'])->middleware('throttle:account-changes')->name('publish.store');
    });
    Route::get('/{application}', [ApplicationController::class, 'show'])->name('show');
    Route::post('/{application}/secret/reveal', [ApplicationCredentialsController::class, 'reveal'])->middleware('throttle:one-time-secrets')->block(10, 5)->name('secret.reveal');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/account/confirm-password', [SecurityController::class, 'passwordForm'])->name('password.confirm');
    Route::post('/account/confirm-password', [SecurityController::class, 'confirmPassword'])->middleware('throttle:password-confirmation')->name('password.confirm.store');
});
