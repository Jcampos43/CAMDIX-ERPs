<?php

use App\Http\Controllers\Api\ReporteDiferenciasCambioOperativoController;
use Illuminate\Support\Facades\Route;

/**
 * Cierre de rutas para incluir dentro del grupo protegido por auth:sanctum
 * y empresa.contexto en routes/api.php.
 */
return static function (): void {
    Route::get('/reportes/diferencias-cambio-operativas', [ReporteDiferenciasCambioOperativoController::class, 'index']);
    Route::get('/reportes/diferencias-cambio-operativas/exportar', [ReporteDiferenciasCambioOperativoController::class, 'exportar']);
};
