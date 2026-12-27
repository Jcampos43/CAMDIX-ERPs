<?php

use App\Http\Controllers\HealthReadinessController;
use Illuminate\Support\Facades\Route;

Route::get('/ready', HealthReadinessController::class)->name('readiness');

Route::get('/', function () {
    return view('welcome');
});
