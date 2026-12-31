<?php

use App\Http\Controllers\OAuth\AuthorizationController;
use App\Http\Controllers\OAuth\ClientLogoController;
use App\Http\Controllers\OAuth\ConsentController;
use App\Http\Controllers\OAuth\IntrospectTokenController;
use App\Http\Controllers\OAuth\LogoutController;
use App\Http\Controllers\OAuth\OidcMetadataController;
use App\Http\Controllers\OAuth\RevokeTokenController;
use App\Http\Controllers\OAuth\TokenController;
use App\Http\Controllers\OAuth\UserInfoController;
use App\Http\Middleware\OAuthResponse;
use Illuminate\Support\Facades\Route;

Route::middleware(OAuthResponse::class)->group(function (): void {
    Route::get('/.well-known/openid-configuration', [OidcMetadataController::class, 'discovery'])->name('oidc.discovery');
    Route::get('/.well-known/jwks.json', [OidcMetadataController::class, 'keys'])->name('oidc.jwks');
});

Route::prefix('oauth')->name('passport.')->middleware(OAuthResponse::class)->group(function (): void {
    // Back-channel protocol endpoints deliberately have no browser session or CSRF middleware.
    Route::post('/token', [TokenController::class, 'store'])->middleware('throttle:oauth-token')->name('token');
    Route::post('/revoke', RevokeTokenController::class)->middleware('throttle:oauth-revoke')->name('revoke');
    Route::post('/introspect', IntrospectTokenController::class)->middleware('throttle:oauth-introspect')->name('introspect');
    Route::match(['GET', 'POST'], '/userinfo', UserInfoController::class)->middleware('throttle:oidc-userinfo')->name('userinfo');
    // An app's own form cannot carry a CSRF token, so this one changes nothing: it only opens the page below.
    Route::post('/logout', [LogoutController::class, 'open'])->middleware('throttle:oauth-logout')->name('logout.open');
    Route::middleware(['web', 'throttle:oauth-logout'])->group(function (): void {
        Route::get('/logout', [LogoutController::class, 'show'])->name('logout');
        Route::post('/logout/confirm', [LogoutController::class, 'confirm'])->name('logout.confirm');
    });
    Route::get('/clients/{client}/logo', ClientLogoController::class)->middleware(['web', 'auth', 'verified', 'throttle:client-logos'])->name('client.logo');
    Route::middleware(['web', 'throttle:oauth-authorize'])->group(function (): void {
        // Passport validates the redirect before it prompts a guest to sign in.
        Route::get('/authorize', [AuthorizationController::class, 'authorize'])->name('authorizations.authorize');
        Route::middleware(['auth', 'verified'])->group(function (): void {
            Route::post('/authorize', [ConsentController::class, 'approve'])->name('authorizations.approve');
            Route::delete('/authorize', [ConsentController::class, 'deny'])->name('authorizations.deny');
        });
    });
});
