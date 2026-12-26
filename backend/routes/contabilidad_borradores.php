<?php

use App\Http\Controllers\Api\ContabilidadPreliminarController;
use App\Http\Controllers\Api\PresentacionFinancieraPreliminarController;
use App\Http\Controllers\Api\SimulacionIntegracionContablePreliminarController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:sanctum', 'empresa.contexto', 'suscripcion.limites'])->prefix('contabilidad')->group(function (): void {
        Route::get('/cuentas', [ContabilidadPreliminarController::class, 'cuentas'])->name('contabilidad.cuentas.index');
        Route::get('/centros-costo', [ContabilidadPreliminarController::class, 'centrosCosto'])->name('contabilidad.centros-costo.index');
        Route::get('/periodos', [ContabilidadPreliminarController::class, 'periodos'])->name('contabilidad.periodos.index');
        Route::get('/periodos/{periodo}/reaperturas', [ContabilidadPreliminarController::class, 'historialReaperturas'])->whereNumber('periodo')->name('contabilidad.periodos.reaperturas.index');
        Route::get('/comprobantes-borrador', [ContabilidadPreliminarController::class, 'comprobantes'])->name('contabilidad.comprobantes.index');
        Route::get('/comprobantes-borrador/{comprobante}', [ContabilidadPreliminarController::class, 'mostrarBorrador'])->whereNumber('comprobante')->name('contabilidad.comprobantes.show');
        Route::get('/reglas-integracion', [ContabilidadPreliminarController::class, 'reglasIntegracion'])->name('contabilidad.reglas-integracion.index');
        Route::get('/reglas-integracion/{regla}', [ContabilidadPreliminarController::class, 'mostrarReglaIntegracion'])->whereNumber('regla')->name('contabilidad.reglas-integracion.show');
        Route::get('/reglas-integracion/{regla}/simulaciones', [SimulacionIntegracionContablePreliminarController::class, 'index'])->whereNumber('regla')->name('contabilidad.reglas-integracion.simulaciones.index');
        Route::get('/reportes/balanza-preliminar', [ContabilidadPreliminarController::class, 'balanzaPreliminar'])->name('contabilidad.reportes.balanza-preliminar');
        Route::get('/reportes/balanza-preliminar/exportar', [ContabilidadPreliminarController::class, 'exportarBalanzaPreliminar'])->name('contabilidad.reportes.balanza-preliminar.exportar');
        Route::get('/presentacion-financiera-preliminar/cuentas', [PresentacionFinancieraPreliminarController::class, 'buscarCuentas'])->name('contabilidad.presentacion-preliminar.cuentas');
        Route::get('/presentacion-financiera-preliminar', [PresentacionFinancieraPreliminarController::class, 'mostrar'])->name('contabilidad.presentacion-preliminar.show');
        Route::post('/presentacion-financiera-preliminar', [PresentacionFinancieraPreliminarController::class, 'guardar'])->middleware('suscripcion.escritura')->name('contabilidad.presentacion-preliminar.store');
        Route::get('/reportes/presentacion-financiera-preliminar', [PresentacionFinancieraPreliminarController::class, 'simular'])->name('contabilidad.reportes.presentacion-preliminar');
        Route::get('/reportes/presentacion-financiera-preliminar/exportar', [PresentacionFinancieraPreliminarController::class, 'exportar'])->name('contabilidad.reportes.presentacion-preliminar.exportar');
        Route::middleware('suscripcion.escritura')->group(function (): void {
            Route::post('/cuentas', [ContabilidadPreliminarController::class, 'crearCuenta'])->name('contabilidad.cuentas.store');
            Route::patch('/cuentas/{cuenta}', [ContabilidadPreliminarController::class, 'actualizarCuenta'])->whereNumber('cuenta')->name('contabilidad.cuentas.update');
            Route::post('/centros-costo', [ContabilidadPreliminarController::class, 'crearCentroCosto'])->name('contabilidad.centros-costo.store');
            Route::patch('/centros-costo/{centro}', [ContabilidadPreliminarController::class, 'actualizarCentroCosto'])->whereNumber('centro')->name('contabilidad.centros-costo.update');
            Route::post('/periodos', [ContabilidadPreliminarController::class, 'crearPeriodo'])->name('contabilidad.periodos.store');
            Route::post('/periodos/{periodo}/cerrar', [ContabilidadPreliminarController::class, 'cerrarPeriodo'])->whereNumber('periodo')->name('contabilidad.periodos.close');
            Route::post('/periodos/{periodo}/reabrir', [ContabilidadPreliminarController::class, 'reabrirPeriodo'])->whereNumber('periodo')->name('contabilidad.periodos.reopen');
            Route::post('/periodos/{periodo}/comprobantes-borrador', [ContabilidadPreliminarController::class, 'crearBorrador'])->whereNumber('periodo')->name('contabilidad.comprobantes.store');
            Route::put('/comprobantes-borrador/{comprobante}', [ContabilidadPreliminarController::class, 'actualizarBorrador'])->whereNumber('comprobante')->name('contabilidad.comprobantes.update');
            Route::post('/comprobantes-borrador/{comprobante}/cancelar', [ContabilidadPreliminarController::class, 'cancelarBorrador'])->whereNumber('comprobante')->name('contabilidad.comprobantes.cancel');
            Route::post('/reglas-integracion', [ContabilidadPreliminarController::class, 'crearReglaIntegracion'])->name('contabilidad.reglas-integracion.store');
            Route::put('/reglas-integracion/{regla}', [ContabilidadPreliminarController::class, 'actualizarReglaIntegracion'])->whereNumber('regla')->name('contabilidad.reglas-integracion.update');
            Route::post('/reglas-integracion/{regla}/simulaciones', [SimulacionIntegracionContablePreliminarController::class, 'store'])->whereNumber('regla')->name('contabilidad.reglas-integracion.simulaciones.store');
        });
    });
};
