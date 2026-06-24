<?php

use App\Http\Controllers\PredictionController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorldCupController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']));

Route::get('/teams', [TeamController::class, 'index']);
Route::get('/wc2026', [WorldCupController::class, 'index']);
Route::get('/wc2026/fixtures', [WorldCupController::class, 'fixtures']);
Route::get('/wc2026/bracket', [WorldCupController::class, 'bracket']);
Route::get('/predict', [PredictionController::class, 'predict']);
