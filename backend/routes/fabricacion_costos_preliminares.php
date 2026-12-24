<?php

use App\Http\Controllers\Api\SimulacionCostoProduccionController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])->group(function (): void {
        Route::get('/fabricacion/ordenes/{orden}/costos-preliminares/simulaciones', [SimulacionCostoProduccionController::class, 'index'])
            ->whereNumber('orden');
        Route::post('/fabricacion/ordenes/{orden}/costos-preliminares/simulaciones', [SimulacionCostoProduccionController::class, 'store'])
            ->middleware('suscripcion.escritura')
            ->whereNumber('orden');
    });
};
