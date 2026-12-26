<?php

use App\Http\Controllers\Api\InventarioRecalculoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'empresa.contexto'])->group(function (): void {
    Route::get('/inventario/recalculos/candidatos', [InventarioRecalculoController::class, 'candidatos']);
    Route::get('/inventario/recalculos', [InventarioRecalculoController::class, 'historial']);
    Route::get('/inventario/recalculos/{recalculo}', [InventarioRecalculoController::class, 'detalleHistorial'])->whereNumber('recalculo');
    Route::post('/inventario/recalculos/simular', [InventarioRecalculoController::class, 'simular']);

    Route::post('/inventario/recalculos/aplicar', [InventarioRecalculoController::class, 'aplicar'])
        ->middleware(['suscripcion.escritura', 'suscripcion.limites']);
});
