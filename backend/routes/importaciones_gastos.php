<?php

use App\Http\Controllers\Api\DocumentoSeguimientoImportacionController;
use App\Http\Controllers\Api\GastoImportacionPreliminarController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])->group(function (): void {
        Route::get('/compras/embarques/{embarque}/documentos', [DocumentoSeguimientoImportacionController::class, 'index'])
            ->whereNumber('embarque');
        Route::get('/compras/embarques/{embarque}/documentos/{documento}/descargar', [DocumentoSeguimientoImportacionController::class, 'descargar'])
            ->whereNumber(['embarque', 'documento'])
            ->name('importaciones.expedientes.documentos.descargar');
        Route::middleware('suscripcion.escritura')->post(
            '/compras/embarques/{embarque}/documentos',
            [DocumentoSeguimientoImportacionController::class, 'store'],
        )->whereNumber('embarque');
        Route::get('/compras/embarques/{embarque}/gastos-preliminares/resumen', [GastoImportacionPreliminarController::class, 'resumen'])
            ->whereNumber('embarque');
        Route::get('/compras/embarques/{embarque}/gastos-preliminares/resumen/exportar', [GastoImportacionPreliminarController::class, 'exportarResumen'])
            ->whereNumber('embarque');
        Route::get('/compras/embarques/{embarque}/gastos-preliminares', [GastoImportacionPreliminarController::class, 'index'])
            ->whereNumber('embarque');
        Route::get('/compras/embarques/{embarque}/gastos-preliminares/{gasto}/documentos', [GastoImportacionPreliminarController::class, 'documentos'])
            ->whereNumber(['embarque', 'gasto']);
        Route::get('/compras/embarques/{embarque}/gastos-preliminares/{gasto}/documentos/{documento}/descargar', [GastoImportacionPreliminarController::class, 'descargarDocumento'])
            ->whereNumber(['embarque', 'gasto', 'documento'])
            ->name('importaciones.gastos.documentos.descargar');
        Route::middleware('suscripcion.escritura')->post(
            '/compras/embarques/{embarque}/gastos-preliminares',
            [GastoImportacionPreliminarController::class, 'store'],
        )->whereNumber('embarque');
        Route::middleware('suscripcion.escritura')->post(
            '/compras/embarques/{embarque}/gastos-preliminares/{gasto}/documentos',
            [GastoImportacionPreliminarController::class, 'subirDocumento'],
        )->whereNumber(['embarque', 'gasto']);
    });
};
