<?php

use App\Http\Controllers\Api\BathroomController;
use Illuminate\Support\Facades\Route;

Route::post('/bathroom/update', [BathroomController::class, 'update']);

Route::get('/bathroom/status', [BathroomController::class, 'status']);
