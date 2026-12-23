<?php

use App\Http\Controllers\Api\ReporteFabricacionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])->group(function (): void {
    Route::get('/reportes/fabricacion/ordenes', [ReporteFabricacionController::class, 'ordenes']);
    Route::get('/reportes/fabricacion/ordenes/exportar', [ReporteFabricacionController::class, 'exportarOrdenes']);
});
