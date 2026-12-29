<?php

use App\Http\Controllers\AetherExampleController;
use Illuminate\Support\Facades\Route;

// Add to routes/web.php so session and CSRF middleware remain enabled.
// Session blocking requires a lock-capable cache such as database or Redis.
Route::get('/aether-example', [AetherExampleController::class, 'show'])->block();
Route::get('/auth/aether', [AetherExampleController::class, 'redirect'])->middleware('throttle:10,1')->block();
Route::get('/auth/aether/callback', [AetherExampleController::class, 'callback'])->middleware('throttle:10,1')->block();
Route::post('/auth/aether/logout', [AetherExampleController::class, 'logout'])->block();
