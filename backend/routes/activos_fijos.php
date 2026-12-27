<?php

use App\Http\Controllers\Api\ActivoFijoController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])
        ->prefix('activos-fijos')->group(function (): void {
            Route::get('/', [ActivoFijoController::class, 'index'])->name('activos-fijos.index');
            Route::post('/', [ActivoFijoController::class, 'store'])->middleware('suscripcion.escritura')->name('activos-fijos.store');
            Route::get('/ubicaciones', [ActivoFijoController::class, 'ubicaciones'])->name('activos-fijos.ubicaciones');
            Route::get('/depreciacion/simulacion', [ActivoFijoController::class, 'simularPortafolioDepreciacion'])->name('activos-fijos.depreciacion.portafolio');
            Route::get('/depreciacion/simulacion/exportar', [ActivoFijoController::class, 'exportarPortafolioDepreciacion'])->name('activos-fijos.depreciacion.portafolio.exportar');
            Route::get('/{activo}', [ActivoFijoController::class, 'show'])->whereNumber('activo')->name('activos-fijos.show');
            Route::patch('/{activo}', [ActivoFijoController::class, 'update'])->whereNumber('activo')->middleware('suscripcion.escritura')->name('activos-fijos.update');
            Route::post('/{activo}/transferencias', [ActivoFijoController::class, 'transferir'])->whereNumber('activo')->middleware('suscripcion.escritura')->name('activos-fijos.transferir');
            Route::post('/{activo}/bajas', [ActivoFijoController::class, 'darBaja'])->whereNumber('activo')->middleware('suscripcion.escritura')->name('activos-fijos.bajas.store');
            Route::post('/{activo}/bajas/revertir', [ActivoFijoController::class, 'revertirBaja'])->whereNumber('activo')->middleware('suscripcion.escritura')->name('activos-fijos.bajas.revertir');
            Route::post('/{activo}/politicas-depreciacion', [ActivoFijoController::class, 'crearPoliticaDepreciacion'])->whereNumber('activo')->middleware('suscripcion.escritura')->name('activos-fijos.politicas-depreciacion.store');
            Route::get('/{activo}/depreciacion/simulacion', [ActivoFijoController::class, 'simularDepreciacion'])->whereNumber('activo')->name('activos-fijos.depreciacion.simular');
        });
};
