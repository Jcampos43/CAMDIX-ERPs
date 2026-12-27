<?php

use App\Http\Controllers\Api\SimulacionElectronicaDePruebaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'empresa.contexto'])
    ->prefix('documentos-financieros-venta/{documento}/simulaciones-cpe-prueba')
    ->group(function (): void {
        Route::get('/', [SimulacionElectronicaDePruebaController::class, 'index']);
        Route::post('/', [SimulacionElectronicaDePruebaController::class, 'store']);
        Route::post('/{simulacion}/reintentar', [SimulacionElectronicaDePruebaController::class, 'reintentar']);
    });
