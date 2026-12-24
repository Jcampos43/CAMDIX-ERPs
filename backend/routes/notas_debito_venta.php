<?php

use App\Http\Controllers\Api\NotaDebitoVentaController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])->group(function (): void {
        Route::get('/notas-debito-venta', [NotaDebitoVentaController::class, 'index']);
        Route::get('/notas-debito-venta/{nota}', [NotaDebitoVentaController::class, 'show'])->whereNumber('nota');
        Route::middleware('suscripcion.escritura')->group(function (): void {
            Route::post('/notas-debito-venta', [NotaDebitoVentaController::class, 'emitir']);
            Route::post('/notas-debito-venta/{nota}/revertir', [NotaDebitoVentaController::class, 'revertir'])->whereNumber('nota');
        });
    });
};
