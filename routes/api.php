<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/internal/push/run',App\Http\Controllers\PushRunnerController::class)->middleware('throttle:12,1');
