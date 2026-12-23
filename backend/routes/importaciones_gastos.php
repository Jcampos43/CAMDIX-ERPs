<?php

use App\Http\Controllers\Api\GastoImportacionPreliminarController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])->group(function (): void {
        Route::get('/compras/embarques/{embarque}/gastos-preliminares/resumen', [GastoImportacionPreliminarController::class, 'resumen'])
            ->whereNumber('embarque');
        Route::get('/compras/embarques/{embarque}/gastos-preliminares/resumen/exportar', [GastoImportacionPreliminarController::class, 'exportarResumen'])
            ->whereNumber('embarque');
        Route::get('/compras/embarques/{embarque}/gastos-preliminares', [GastoImportacionPreliminarController::class, 'index'])
            ->whereNumber('embarque');
        Route::middleware('suscripcion.escritura')->post(
            '/compras/embarques/{embarque}/gastos-preliminares',
            [GastoImportacionPreliminarController::class, 'store'],
        )->whereNumber('embarque');
    });
};
