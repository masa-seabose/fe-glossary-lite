<?php

use App\Http\Controllers\TermController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['status' => 'ok', 'app' => 'fe-glossary-lite']);
Route::get('/categories', [TermController::class, 'categories']);
Route::get('/terms', [TermController::class, 'index']);
Route::get('/terms/{term:slug}', [TermController::class, 'show']);
Route::post('/search', [TermController::class, 'search']);
