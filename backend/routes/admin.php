<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminTermController;
use App\Http\Middleware\RequireAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Loaded from web.php so session cookies and CSRF protection are available.
Route::get('/api/navigation', function (Request $request) {
    $slug = config('admin.slug');

    return response()->json([
        'admin_path' => $slug && $request->user()?->is_admin ? '/'.$slug : null,
    ])->header('Cache-Control', 'private, no-store');
});

$slug = config('admin.slug');
if ($slug === null) {
    return;
}

Route::prefix('api/'.$slug)->group(function () {
    Route::get('/session', [AdminAuthController::class, 'session']);
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware(['auth', RequireAdmin::class])->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        Route::put('/password', [AdminAuthController::class, 'password']);
        Route::get('/search-settings', [\App\Http\Controllers\AdminSearchSettingsController::class, 'show']);
        Route::put('/search-settings', [\App\Http\Controllers\AdminSearchSettingsController::class, 'update']);
        Route::post('/search-comparison', \App\Http\Controllers\AdminSearchComparisonController::class);
        Route::get('/terms', [AdminTermController::class, 'index']);
        Route::get('/term-options', [AdminTermController::class, 'options']);
        Route::get('/terms/{term:slug}', [AdminTermController::class, 'show']);
        Route::post('/terms', [AdminTermController::class, 'store']);
        Route::put('/terms/{term:slug}', [AdminTermController::class, 'update']);
    });
});
