<?php

use App\Http\Controllers\Api\PasarelaSaasPruebaController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::prefix('plataforma/pasarela-prueba')
        ->middleware(['auth:sanctum', 'plataforma.operador'])
        ->group(function (): void {
            Route::get('/estado', [PasarelaSaasPruebaController::class, 'estado']);
            Route::post('/simular', [PasarelaSaasPruebaController::class, 'simular']);
            Route::post('/webhook', [PasarelaSaasPruebaController::class, 'webhook']);
            Route::get('/eventos', [PasarelaSaasPruebaController::class, 'eventos']);
        });
};
