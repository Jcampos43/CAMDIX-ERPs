<?php

use App\Http\Controllers\Api\DocumentoFinancieroVentaController;
use App\Http\Controllers\Api\SimulacionElectronicaDePruebaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'empresa.contexto'])
    ->prefix('documentos-financieros-venta/{documento}/simulaciones-cpe-prueba')
    ->group(function (): void {
        Route::get('/', [SimulacionElectronicaDePruebaController::class, 'index']);
        Route::post('/', [SimulacionElectronicaDePruebaController::class, 'store']);
        Route::post('/{simulacion}/reintentar', [SimulacionElectronicaDePruebaController::class, 'reintentar']);
    });

Route::middleware(['auth:sanctum', 'empresa.contexto', 'throttle:3,1'])
    ->post('/documentos-financieros-venta/{documento}/validacion-sunat-beta', [DocumentoFinancieroVentaController::class, 'validarSunatBeta']);
