<?php

use App\Http\Controllers\Api\LiquidacionImportacionPreliminarController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])->group(function (): void {
        Route::get(
            '/compras/embarques/{embarque}/liquidaciones-preliminares',
            [LiquidacionImportacionPreliminarController::class, 'index'],
        )->whereNumber('embarque');
        Route::get(
            '/compras/embarques/{embarque}/liquidaciones-preliminares/{liquidacion}',
            [LiquidacionImportacionPreliminarController::class, 'show'],
        )->whereNumber(['embarque', 'liquidacion']);
        Route::middleware('suscripcion.escritura')->post(
            '/compras/embarques/{embarque}/liquidaciones-preliminares/simular',
            [LiquidacionImportacionPreliminarController::class, 'store'],
        )->whereNumber('embarque');
    });
};
