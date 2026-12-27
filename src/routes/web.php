<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SocialAuthController;

Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect']);
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback']);
Route::get('/auth/social/confirm', [SocialAuthController::class, 'confirm'])->middleware('throttle:10,1')->block();
Route::post('/auth/social/complete', [SocialAuthController::class, 'complete'])->middleware('throttle:10,1')->block();

// Serve React SPA for all non-API routes
Route::get('{path?}', fn() => view('app'))
    ->where('path', '^(?!api/).*')
    ->name('spa');
